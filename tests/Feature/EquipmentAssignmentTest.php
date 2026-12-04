<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\Item;
use App\Models\User;
use App\StockManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->unit = Equipment::factory()->create();
});

test('guests and viewers cannot assign or return but viewers can read history', function () {
    $url = route('equipment.assign', $this->unit);
    $this->get(route('equipment.show', $this->unit))->assertRedirectToRoute('login');
    $this->post($url, ['submission_key' => (string) Str::uuid()])->assertRedirectToRoute('login');
    $record = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->admin);
    $return = route('equipment.return', [$this->unit, $record]);
    $this->post($return)->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Demo Person')->assertDontSee('Return equipment');
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Other Demo'])->assertForbidden();
    $this->post($return)->assertForbidden();
    expect($this->unit->fresh()->status)->toBe('assigned');
});

test('assignment return and reassignment preserve recipients dates and both actors', function () {
    $this->travelTo(now()->startOfSecond());
    $this->actingAs($this->admin);
    $url = route('equipment.assign', $this->unit);
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Assign equipment')->assertDontSee('@endcan');
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Demo One', 'recipient_department' => 'Demo Office', 'assigned_by' => 999, 'assigned_at' => '2000-01-01'])->assertSessionHasNoErrors()->assertRedirectToRoute('equipment.show', $this->unit);
    $first = EquipmentAssignment::sole();
    expect($first->assigned_by)->toBe($this->admin->id)->and($first->assigned_at->equalTo(now()))->toBeTrue();
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->unit->fresh()->currentAssignment->id)->toBe($first->id);
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Demo Two'])->assertSessionHasErrors('equipment');
    $this->assertDatabaseCount('equipment_assignments', 1);
    $otherAdmin = User::factory()->administrator()->create();
    $this->actingAs($otherAdmin);
    $this->travel(1)->hours();
    $this->post(route('equipment.return', [$this->unit, $first]), ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasNoErrors();
    expect($first->fresh()->returned_by)->toBe($otherAdmin->id)->and($first->fresh()->returned_at->equalTo(now()))->toBeTrue();
    expect($this->unit->fresh()->status)->toBe('available')->and($this->unit->fresh()->currentAssignment)->toBeNull();
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Demo Two'])->assertSessionHasNoErrors();
    $this->post(route('equipment.return', [$this->unit, $first]), ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasErrors('equipment');
    expect($this->unit->fresh()->status)->toBe('assigned');
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Demo One')->assertSee('Demo Two')->assertSee('Demo Office')->assertDontSee('@endif');
    $this->assertDatabaseCount('equipment_assignments', 2);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('assignment rejects missing and oversized recipient details', function () {
    $this->actingAs($this->admin);
    $this->post(route('equipment.assign', $this->unit), [])->assertSessionHasErrors('recipient_name');
    $this->post(route('equipment.assign', $this->unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => str_repeat('x', 256), 'recipient_department' => str_repeat('x', 256)])->assertSessionHasErrors(['recipient_name', 'recipient_department']);
    $this->assertDatabaseCount('equipment_assignments', 0);
});

test('unavailable equipment and invalid parents cannot be assigned', function (string $state) {
    if (in_array($state, ['maintenance', 'retired'])) {
        $this->unit = Equipment::factory()->create(['status' => $state]);
    } elseif ($state === 'archived') {
        $this->unit->delete();
    } elseif ($state === 'inactive item') {
        $this->unit->item->update(['is_active' => false]);
    } elseif ($state === 'archived item') {
        $this->unit->item->delete();
    } elseif ($state === 'inactive location') {
        $this->unit->location->update(['is_active' => false]);
    } else {
        $this->unit->location->delete();
    }
    $this->actingAs($this->admin)->post(route('equipment.assign', $this->unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Demo Recipient'])->assertStatus($state === 'archived' ? 404 : 302);
    $this->assertDatabaseCount('equipment_assignments', 0);
})->with(['maintenance', 'retired', 'archived', 'inactive item', 'archived item', 'inactive location', 'archived location']);

test('return rejects another equipment assignment and repeated returns', function () {
    $manager = app(EquipmentAssignmentManager::class);
    $record = $manager->assign($this->unit, 'Demo Person', null, $this->admin);
    $other = Equipment::factory()->create();
    $this->actingAs($this->admin)->post(route('equipment.return', [$other, $record]), ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasErrors('equipment');
    $this->unit->item->update(['is_active' => false]);
    $this->unit->location->delete();
    $url = route('equipment.return', [$this->unit, $record]);
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasNoErrors();
    $this->post($url, ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasErrors('equipment');
    expect($this->unit->fresh()->status)->toBe('available');
});

test('history cannot be rewritten deleted or bypassed through equipment status', function () {
    $record = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->admin);
    expect(fn () => $record->delete())->toThrow(LogicException::class);
    $record->recipient_name = 'Changed';
    expect(fn () => $record->save())->toThrow(LogicException::class);
    expect(fn () => $this->unit->fresh()->update(['status' => 'available']))->toThrow(ValidationException::class);
    expect(fn () => $this->unit->fresh()->delete())->toThrow(ValidationException::class);
    expect($record->fresh()->recipient_name)->toBe('Demo Person');
});

test('failed equipment status write rolls back assignment history', function () {
    Equipment::updating(function (): never {
        throw new RuntimeException('Simulated failure');
    });
    try {
        expect(fn () => app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->admin))->toThrow(RuntimeException::class);
    } finally {
        Equipment::clearBootedModels();
    }
    $this->assertDatabaseCount('equipment_assignments', 0);
    expect($this->unit->fresh()->status)->toBe('available');
});

test('assigned status cannot be selected during registration and stock arithmetic is unchanged', function () {
    $this->actingAs($this->admin)->post(route('equipment.store'), ['item_id' => $this->unit->item_id, 'location_id' => $this->unit->location_id, 'asset_tag' => 'DEMO-NEW', 'brand' => 'Demo', 'model' => 'Demo', 'status' => 'assigned'])->assertSessionHasErrors('status');
    $stock = Item::factory()->create(['tracking_type' => 'stock']);
    $manager = app(StockManager::class);
    $manager->receive($stock, $this->unit->location, '10.5000', $this->admin);
    $movement = $manager->issue($stock, $this->unit->location, '2.2500', $this->admin);
    expect($movement->quantity_after)->toBe('8.2500');
    app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->admin);
    expect(fn () => $manager->issue($this->unit->item, $this->unit->location, '1', $this->admin))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('stock_movements', 2);
});

test('database reservation prevents a second active assignment while allowing returned history', function () {
    $record = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo One', null, $this->admin);
    $duplicate = $record->replicate();
    expect(fn () => $duplicate->save())->toThrow(UniqueConstraintViolationException::class);
    app(EquipmentAssignmentManager::class)->returnEquipment($this->unit, $record, $this->admin);
    $record->refresh();
    $record->returned_at = now()->addDay();
    expect(fn () => $record->save())->toThrow(LogicException::class);
    $next = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Two', null, $this->admin);
    expect($next->id)->not->toBe($record->id);
    $this->actingAs($this->admin)->get(route('equipment.index', ['status' => 'assigned']))->assertOk()->assertSee($this->unit->asset_tag);
});

test('failed return rolls back both return details and equipment status', function () {
    $manager = app(EquipmentAssignmentManager::class);
    $record = $manager->assign($this->unit, 'Demo Person', null, $this->admin);
    Equipment::updating(function (): never {
        throw new RuntimeException('Simulated return failure');
    });
    try {
        expect(fn () => $manager->returnEquipment($this->unit, $record, $this->admin))->toThrow(RuntimeException::class);
    } finally {
        Equipment::clearBootedModels();
    }
    expect($record->fresh()->returned_at)->toBeNull()->and($record->fresh()->active_equipment_id)->toBe($this->unit->id);
    expect($this->unit->fresh()->status)->toBe('assigned');
});

test('viewer history is paginated and recipient text is escaped', function () {
    $manager = app(EquipmentAssignmentManager::class);
    foreach (range(1, 16) as $number) {
        $record = $manager->assign($this->unit, 'Demo Recipient '.$number, null, $this->admin);
        $manager->returnEquipment($this->unit, $record, $this->admin);
    }
    $manager->assign($this->unit, '<script>demo()</script>', null, $this->admin);
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertDontSee('<script>demo()</script>', false)->assertSee('&lt;script&gt;demo()&lt;/script&gt;', false)->assertViewHas('timeline', fn ($history): bool => $history->total() === 33 && $history->count() === 15);
    $this->get(route('equipment.show', [$this->unit, 'page' => 3]))->assertOk()->assertSee('Demo Recipient 1');
});

test('long equipment details and recipients retain readable content and bounded layout', function () {
    $this->unit->update(['asset_tag' => str_repeat('A', 255), 'brand' => str_repeat('B', 255), 'model' => str_repeat('M', 255)]);
    $this->actingAs($this->admin);
    app(EquipmentAssignmentManager::class)->assign($this->unit, str_repeat('R', 255), null, $this->admin);
    $page = $this->get(route('equipment.show', $this->unit))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    $heading = $xpath->query('//h1')->item(0);
    expect($heading->textContent)->toBe(str_repeat('A', 255));
    expect($heading->getAttribute('title'))->toBe(str_repeat('A', 255));
    expect($heading->getAttribute('class'))->toContain('truncate');
    foreach ([str_repeat('B', 255), str_repeat('M', 255), str_repeat('R', 255)] as $detail) {
        $node = $xpath->query('//*[contains(@class, "wrap-anywhere") and contains(., "'.$detail.'")]')->item(0);
        expect($node)->not->toBeNull();
    }
});
