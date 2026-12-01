<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});
test('stock home has exactly one entry per operation and a distinct count history section', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, Location::factory()->create(), '5');
    $page = $this->get(route('balances.index'))->assertOk()->assertSee('Not counted yet');
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@href="'.route('counts.create').'"]')->length)->toBe(1);
    expect($xpath->query('//a[@href="'.route('counts.index').'"]')->length)->toBe(0);
    $page->assertSee('New stock count')->assertDontSee('Stock sections')->assertDontSee('>Stock counts<', false);
    $this->get(route('counts.index'))->assertOk()->assertSee('No stock counts recorded')->assertSee('Physical count history');
});
test('count history is searchable evidence after confirmation rather than another entry form', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    app(StockManager::class)->count($item, $location, '2.25', '0', '3', 'Fictional cupboard observation', auth()->user(), (string) Str::uuid());
    $this->get(route('counts.index', ['q' => 'cupboard']))->assertOk()->assertSee('2.25')->assertSee('Fictional cupboard observation')->assertSee($item->name);
    $this->get(route('counts.index', ['q' => 'missing']))->assertOk()->assertSee('No results found')->assertDontSee('Fictional cupboard observation');
});

test('stock item and location overviews combine real positions counts custody and contextual entry points', function () {
    $stock = Item::factory()->create(['tracking_type' => 'stock', 'name' => 'Fictional A4 paper']);
    $place = Location::factory()->create(['name' => 'Fictional branch']);
    app(StockManager::class)->count($stock, $place, '2.25', '0', '3', 'Fictional count', auth()->user(), (string) Str::uuid());
    $unit = Equipment::factory()->create(['location_id' => $place->id]);
    expect(substr_count($this->get(route('equipment.index'))->assertOk()->getContent(), '>Current records</option>'))->toBe(1);
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, auth()->user());
    $this->get(route('items.show', $stock))->assertOk()->assertSee('Stock by location')->assertSee('2.25')->assertSee('Replenish')->assertSee($place->name)->assertSee('Count history');
    $this->get(route('locations.show', $place))->assertOk()->assertSee('Fictional A4 paper')->assertDontSee($unit->asset_tag);
    $this->get(route('locations.show', [$place, 'section' => 'equipment']))->assertOk()->assertSee($unit->asset_tag)->assertSee('Fictional recipient');
    $this->get(route('locations.show', [$place, 'section' => 'equipment', 'equipment_status' => 'available']))->assertOk()->assertDontSee($unit->asset_tag);
    $this->get(route('stock.create', ['operation' => 'issue', 'item' => $stock->id, 'location' => $place->id]))->assertOk()->assertSee('value="'.$stock->id.'" data-unit', false);
    $this->actingAs(User::factory()->create())->get(route('items.show', $stock))->assertOk()->assertDontSee('Edit item')->assertDontSee('Manage record')->assertDontSee('New stock count');
});
test('equipment metadata edits preserve identity custody location and operational status', function () {
    $unit = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, auth()->user());
    $this->put(route('equipment.update', $unit), ['brand' => 'Corrected brand', 'model' => 'Corrected model', 'serial_number' => 'DEMO-SN', 'status' => 'retired', 'location_id' => 999, 'asset_tag' => 'WRONG'])->assertSessionHasNoErrors();
    expect($unit->fresh()->asset_tag)->toBe($unit->asset_tag)->and($unit->fresh()->status)->toBe('assigned')->and($unit->fresh()->location_id)->toBe($unit->location_id);
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Corrected brand')->assertSee('Fictional recipient')->assertSee('Assigned');
    $this->actingAs(User::factory()->create())->put(route('equipment.update', $unit), ['brand' => 'Wrong', 'model' => 'Wrong'])->assertForbidden();
});
test('documented corrections preserve mistaken movement and reject missing reasons and duplicate changes', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    app(StockManager::class)->receive($item, $location, '3');
    $data = ['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '-3', 'submission_key' => (string) Str::uuid()];
    $this->post(route('stock.store', 'adjust'), $data)->assertSessionHasErrors('reason');
    $data['reason'] = 'Correction: classification error; equipment registered separately';
    $this->post(route('stock.store', 'adjust'), $data)->assertSessionHasNoErrors();
    $this->post(route('stock.store', 'adjust'), $data)->assertSessionHasNoErrors();
    expect($item->stockBalances()->sole()->quantity)->toBe('0.0000');
    expect($item->stockMovements()->count())->toBe(2);
});

test('return for repair connects existing actions without starting repair or moving automatically', function () {
    $unit = Equipment::factory()->create();
    $location = $unit->location_id;
    $assignment = app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, auth()->user());
    $key = (string) Str::uuid();
    $this->post(route('equipment.return', [$unit, $assignment]), ['submission_key' => $key, 'next' => 'repair'])->assertRedirectToRoute('equipment.actions.create', [$unit, 'repair']);
    expect($unit->fresh()->status)->toBe('available')->and($unit->fresh()->location_id)->toBe($location);
    $this->assertDatabaseCount('equipment_events', 0);
    app(EquipmentLifecycleManager::class)->record($unit, 'repair', null, 'Fault reported', auth()->user(), (string) Str::uuid());
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Find an available spare');
    $this->post(route('equipment.return', [$unit, $assignment]), ['submission_key' => $key, 'next' => 'repair'])->assertRedirectToRoute('equipment.show', $unit);
    expect($unit->fresh()->status)->toBe('maintenance');
});
