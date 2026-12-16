<?php

use App\DeletedRecordManager;
use App\DemoWorkspace;
use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Database\Seeders\DemoInventorySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

function deletionConfirmation($test, string $kind, array $ids)
{
    return $test->post(route('record-batches.preview'), ['kind' => $kind, 'ids' => $ids, 'action' => 'delete'])->assertOk();
}

function permanentDeletionConfirmation($test, string $kind, array $ids)
{
    $initial = deletionConfirmation($test, $kind, $ids);
    $test->post(route('record-batches.store'), ['token' => $initial->viewData('token')])->assertSessionHasNoErrors();

    return $test->post(route('deleted-records.preview'), ['records' => array_map(fn ($id) => $kind.':'.$id, $ids), 'action' => 'permanent'])->assertOk();
}

test('unused item deletion has one compact confirmation and needs no typed word', function () {
    $item = Item::factory()->create(['name' => 'Fictional notebook']);
    $confirmation = deletionConfirmation($this, 'items', [$item->id])->assertSee('Delete Fictional notebook?')->assertSee('>Delete</button>', false);
    foreach (['Other options', 'Review Archive', 'Eligible', 'Local cleanup', 'CONFIRM', 'INVENTORY_LOCAL_MAINTENANCE', 'related records'] as $text) {
        $confirmation->assertDontSee($text);
    }
    expect($item->fresh())->not->toBeNull();
    $this->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertRedirect(route('items.index'))->assertSessionHas('status', '1 record moved to Deleted Items.');
    expect(Item::withTrashed()->find($item->id)->removed_at)->not->toBeNull();
});

test('used stock deletion removes balances counts and both transfer sides while keeping other stock', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    $a = Location::factory()->create();
    $b = Location::factory()->create();
    $stock = app(StockManager::class);
    $stock->receive($item, $a, '10.1250', $this->admin);
    $stock->transfer($item, $a, $b, '2', 'Fictional transfer', null, $this->admin, (string) Str::uuid());
    $stock->count($item, $a, '8', '8.125', null, 'Fictional check', $this->admin, (string) Str::uuid());
    $stock->receive($other, $a, '3.25', $this->admin);
    $confirmation = permanentDeletionConfirmation($this, 'items', [$item->id])->assertSee('related records')->assertSee('Delete permanently');
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stock_transfers', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 1);
    expect($other->stockBalances()->sole()->quantity)->toBe('3.2500');
    expect($a->fresh())->not->toBeNull();
    expect($b->fresh())->not->toBeNull();
});

test('used equipment deletion removes assignments repairs keys and replacement links but keeps the other unit', function () {
    $replacement = EquipmentReplacement::factory()->create(['user_id' => $this->admin->id]);
    $spare = $replacement->spareEquipment;
    $confirmation = permanentDeletionConfirmation($this, 'equipment', [$replacement->faulty_equipment_id])->assertSee('related records');
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    expect(Equipment::withTrashed()->find($replacement->faulty_equipment_id))->toBeNull();
    expect($spare->fresh()->status)->toBe('assigned');
    expect($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_assignments', 1);
    $this->assertDatabaseCount('equipment_submissions', 1);
});

test('bulk deletion confirms used and unused records together with one total', function () {
    $unused = Item::factory()->create(['name' => 'Fictional unused item']);
    $used = Item::factory()->create(['tracking_type' => 'stock', 'name' => 'Fictional used item']);
    app(StockManager::class)->receive($used, Location::factory()->create(), '1', $this->admin);
    $confirmation = permanentDeletionConfirmation($this, 'items', [$used->id, $unused->id])->assertSee('Delete permanently 2 records?')->assertSee('Fictional unused item')->assertSee('Fictional used item')->assertSee('2 related')->assertSee('max-h-60', false);
    expect(substr_count($confirmation->getContent(), '>Delete permanently</button>'))->toBe(1);
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('items', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('unsafe location scope blocks an entire mixed selection without touching outside history', function () {
    $unused = Location::factory()->create();
    $a = Location::factory()->create();
    $b = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $a, '10', $this->admin);
    app(StockManager::class)->transfer($item, $a, $b, '2', 'Fictional transfer', null, $this->admin, (string) Str::uuid());
    $confirmation = permanentDeletionConfirmation($this, 'locations', [$unused->id, $a->id])->assertSee('Stock transfers also use other locations. Delete the affected items separately.')->assertDontSee('>Delete permanently</button>', false);
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasErrors('operation');
    expect($unused->fresh())->not->toBeNull();
    expect($a->fresh())->not->toBeNull();
    expect($b->fresh())->not->toBeNull();
    $this->assertDatabaseCount('stock_movements', 3);
});

test('equipment moved elsewhere prevents deleting its historical location', function () {
    $a = Location::factory()->create();
    $b = Location::factory()->create();
    $unit = Equipment::factory()->create(['location_id' => $a->id]);
    app(EquipmentLifecycleManager::class)->record($unit, 'transfer', $b, 'Fictional move', $this->admin, (string) Str::uuid());
    $confirmation = permanentDeletionConfirmation($this, 'locations', [$a->id])->assertSee('Equipment now at another location')->assertDontSee('>Delete permanently</button>', false);
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasErrors('operation');
    expect($unit->fresh()->location_id)->toBe($b->id);
    $this->assertDatabaseCount('equipment_events', 1);
});

test('self contained location subtree can be deleted while item definitions and other locations remain', function () {
    $a = Location::factory()->create();
    $child = Location::factory()->create(['parent_id' => $a->id]);
    $outside = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $child, '3', $this->admin);
    Equipment::factory()->create(['location_id' => $child->id]);
    $confirmation = permanentDeletionConfirmation($this, 'locations', [$a->id]);
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    expect($outside->fresh())->not->toBeNull();
    expect($item->fresh())->not->toBeNull();
    $this->assertDatabaseCount('locations', 1);
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('equipment', 0);
});

test('category deletion includes archived children and related equipment without affecting another category', function () {
    $category = ItemCategory::factory()->create();
    $item = Item::factory()->create(['item_category_id' => $category->id, 'tracking_type' => 'asset']);
    $unit = Equipment::factory()->create(['item_id' => $item->id]);
    $item->delete();
    $category->delete();
    $other = Item::factory()->create();
    $confirmation = permanentDeletionConfirmation($this, 'categories', [$category->id]);
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    expect(ItemCategory::withTrashed()->find($category->id))->toBeNull();
    expect(Item::withTrashed()->find($item->id))->toBeNull();
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
    expect($other->fresh())->not->toBeNull();
});

test('shared stocktakes retain other lines and an empty header is removed', function () {
    $demo = Mockery::mock(DemoWorkspace::class)->makePartial();
    $demo->shouldReceive('assertSafe')->andReturnNull();
    app()->instance(DemoWorkspace::class, $demo);
    app(DemoInventorySeeder::class)->run();
    foreach (['DEMO-CABLE', 'DEMO-TONER'] as $index => $code) {
        $item = Item::where('code', $code)->sole();
        $confirmation = permanentDeletionConfirmation($this, 'items', [$item->id]);
        $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stocktakes', $index === 0 ? 1 : 0);
        $this->assertDatabaseCount('stocktake_entries', $index === 0 ? 1 : 0);
    }
});

test('cancelled stale forged expired and replayed deletions cannot unexpectedly change records', function () {
    $item = Item::factory()->create();
    $confirmation = deletionConfirmation($this, 'items', [$item->id]);
    $data = ['token' => $confirmation->viewData('token')];
    $this->get(route('items.index'))->assertOk();
    expect($item->fresh())->not->toBeNull();
    $item->update(['name' => 'Changed after confirmation opened']);
    $this->post(route('record-batches.store'), $data)->assertSessionHasErrors('operation');
    $this->post(route('record-batches.store'), ['token' => 'forged'])->assertSessionHasErrors('operation');
    $confirmation = deletionConfirmation($this, 'items', [$item->id]);
    $data = ['token' => $confirmation->viewData('token')];
    $this->travel(31)->minutes();
    $this->post(route('record-batches.store'), $data)->assertSessionHasErrors('operation');
    $this->travelBack();
    $confirmation = deletionConfirmation($this, 'items', [$item->id]);
    $data = ['token' => $confirmation->viewData('token')];
    $this->post(route('record-batches.store'), $data)->assertSessionHasNoErrors();
    $new = Item::factory()->create();
    $this->post(route('record-batches.store'), $data)->assertSessionHas('status', 'Already completed. Nothing changed.');
    expect($new->fresh())->not->toBeNull();
});

test('deleting with new dependent history requires a new confirmation', function () {
    $unit = Equipment::factory()->create();
    $confirmation = deletionConfirmation($this, 'equipment', [$unit->id]);
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $this->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertSessionHasErrors('operation');
    expect($unit->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_assignments', 1);
});

test('viewers guests and old unsealed requests cannot delete', function () {
    $item = Item::factory()->create();
    $confirmation = deletionConfirmation($this, 'items', [$item->id]);
    $this->post(route('records.update', ['items', $item->id]), ['action' => 'delete', 'confirmation' => 'DELETE'])->assertSessionHasErrors('token');
    $this->actingAs(User::factory()->create());
    $this->post(route('record-batches.preview'), ['kind' => 'items', 'ids' => [$item->id], 'action' => 'delete'])->assertForbidden();
    $this->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertForbidden();
    auth()->logout();
    $this->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertRedirect(route('login'));
    expect($item->fresh())->not->toBeNull();
});

test('mid deletion failure rolls back the complete scope and result ledger', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, Location::factory()->create(), '1', $this->admin);
    $confirmation = permanentDeletionConfirmation($this, 'items', [$item->id]);
    $scope = app(RecordBatchManager::class)->open($this->admin, $confirmation->viewData('token'));
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, 'stock_balances')) {
            throw new RuntimeException('Simulated deletion failure');
        }
    });
    expect(fn () => app(DeletedRecordManager::class)->confirm($this->admin, $scope, app(RecordBatchManager::class)))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('stock_movements', 1);
    $this->assertDatabaseCount('stock_balances', 1);
    $this->assertDatabaseCount('items', 1);
    $this->assertDatabaseCount('record_operations', 1);
});

test('client pages and removed routes do not expose developer controls', function () {
    $this->get(route('items.index'))->assertOk()->assertDontSee('Local maintenance')->assertDontSee('Demo data controls')->assertDontSee('Artisan')->assertDontSee('INVENTORY_LOCAL_MAINTENANCE');
    foreach (['/local-maintenance', '/local-maintenance/preview', '/local-maintenance/export', '/demo-data', '/demo-data/preview'] as $path) {
        $this->get($path)->assertNotFound();
        $this->post($path, ['action' => 'clear'])->assertNotFound();
    }
});

test('record names remain escaped in deletion headings and bulk lists', function () {
    $item = Item::factory()->create(['name' => '<script>alert(1)</script>']);
    $other = Item::factory()->create();
    deletionConfirmation($this, 'items', [$item->id])->assertSee('Delete <script>alert(1)</script>?')->assertDontSee('<script>alert(1)</script>', false);
    deletionConfirmation($this, 'items', [$item->id, $other->id])->assertSee($item->name)->assertDontSee('<script>alert(1)</script>', false);
});

test('a failed equipment confirmation returns to equipment rather than an unrelated listing', function () {
    $unit = Equipment::factory()->create();
    $confirmation = deletionConfirmation($this, 'equipment', [$unit->id]);
    $unit->update(['brand' => 'Changed after confirmation']);
    $this->from(route('record-batches.recover'))->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertSessionHasErrors('operation');
    $this->get(route('record-batches.recover'))->assertRedirect(route('equipment.index'));
    expect($unit->fresh())->not->toBeNull();
});
