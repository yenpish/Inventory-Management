<?php

use App\DemoWorkspace;
use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StocktakeEntry;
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

function allowIsolatedDemoCleanup(): void
{
    $guard = Mockery::mock(DemoWorkspace::class)->makePartial();
    $guard->shouldReceive('assertSafe')->andReturnNull();
    app()->instance(DemoWorkspace::class, $guard);
    DB::statement('CREATE TABLE demo_environment (marker VARCHAR(255) PRIMARY KEY)');
    DB::table('demo_environment')->insert(['marker' => 'inventory-prototype-demo-v1']);
}

test('working sqlite and non demo requests are refused before destructive statements', function () {
    $item = Item::factory()->create();
    $this->get(route('demo-data.index'))->assertForbidden();
    $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertForbidden();
    $this->post(route('demo-data.store'), ['confirmation' => 'DEMO', 'token' => 'anything'])->assertForbidden();
    expect($item->fresh())->not->toBeNull();
});

test('whole demo cleanup preserves accounts schema and replay ledger through restore', function () {
    allowIsolatedDemoCleanup();
    app(DemoInventorySeeder::class)->run();
    $preview = $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertOk()->assertSee('Stock movements')->assertSee('Accounts, schema');
    $data = ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'];
    $this->post(route('demo-data.store'), $data)->assertSessionHasNoErrors();
    foreach (['equipment_replacements', 'stocktakes', 'stocktake_entries', 'items', 'locations', 'item_categories', 'stock_movements', 'stock_counts', 'stock_transfers', 'stock_balances', 'equipment', 'equipment_events', 'equipment_assignments', 'equipment_submissions'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('record_operations', 3);
    $restore = $this->post(route('demo-data.preview'), ['action' => 'restore'])->assertOk();
    $this->post(route('demo-data.store'), ['token' => $restore->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('users', 1);
    expect(Item::where('code', 'DEMO-PAPER')->sole()->stockBalances()->sum('quantity'))->toEqual(14);
    $this->post(route('demo-data.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already completed. Nothing changed.');
    expect(Item::where('code', 'DEMO-PAPER')->exists())->toBeTrue();
});

test('selective item cleanup removes both transfer sides and all observations without touching another item', function () {
    allowIsolatedDemoCleanup();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    $hq = Location::factory()->create();
    $branch = Location::factory()->create();
    $stock = app(StockManager::class);
    $stock->receive($item, $hq, '10', $this->admin);
    $stock->transfer($item, $hq, $branch, '2', 'Fictional transfer', null, $this->admin, (string) Str::uuid());
    $stock->count($item, $hq, '7', '8', '9', 'Fictional count', $this->admin, (string) Str::uuid());
    $stock->receive($other, $hq, '4', $this->admin);
    $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-items', 'ids' => [$item->id]])->assertOk()->assertSee('Both sides');
    expect($preview->viewData('plan')['counts']['stock_transfers'])->toBe(1);
    $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    expect(Item::withTrashed()->find($item->id))->toBeNull();
    $this->assertDatabaseCount('stock_transfers', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 1);
    expect($other->stockBalances()->sole()->quantity)->toBe('4.0000');
});

test('selective equipment cleanup removes custody activity and keys but retains other equipment', function () {
    allowIsolatedDemoCleanup();
    $unit = Equipment::factory()->create();
    $other = Equipment::factory()->create();
    $assignments = app(EquipmentAssignmentManager::class);
    $assignment = $assignments->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $assignments->returnEquipment($unit, $assignment, $this->admin, (string) Str::uuid());
    app(EquipmentLifecycleManager::class)->record($unit, 'repair', null, 'Fictional problem', $this->admin, (string) Str::uuid());
    $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-equipment', 'ids' => [$unit->id]])->assertOk();
    $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
    expect($other->fresh())->not->toBeNull();
    foreach (['equipment_assignments', 'equipment_events', 'equipment_submissions'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

test('stale demo preview invalid confirmation rollback and viewer controls protect data', function () {
    allowIsolatedDemoCleanup();
    $item = Item::factory()->create();
    $preview = $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertOk();
    $data = ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'];
    $this->post(route('demo-data.store'), [...$data, 'confirmation' => 'wrong'])->assertSessionHasErrors('confirmation');
    $item->update(['name' => 'Changed after review']);
    $this->post(route('demo-data.store'), $data)->assertSessionHasErrors('operation');
    expect($item->fresh())->not->toBeNull();
    $this->actingAs(User::factory()->create())->get(route('demo-data.index'))->assertForbidden();
    $this->post(route('demo-data.store'), $data)->assertForbidden();
});

test('demo cleanup rolls back all earlier history deletion when a later statement fails', function () {
    allowIsolatedDemoCleanup();
    app(DemoInventorySeeder::class)->run();
    $workspace = app(DemoWorkspace::class);
    $operations = app(RecordBatchManager::class);
    $scope = $operations->open($this->admin, $operations->seal($this->admin, $workspace->plan('clear')));
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, 'stock_movements')) {
            throw new RuntimeException('Simulated cleanup failure');
        }
    });
    expect(fn () => $workspace->perform($this->admin, $scope, $operations))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('equipment', 7);
    $this->assertDatabaseCount('equipment_assignments', 4);
    $this->assertDatabaseCount('stock_transfers', 2);
    $this->assertDatabaseCount('record_operations', 2);
});

test('selective demo cleanup removes a cross unit replacement link and preserves the unselected spare custody', function () {
    allowIsolatedDemoCleanup();
    $replacement = EquipmentReplacement::factory()->create();
    $spare = $replacement->spareEquipment;
    $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-equipment', 'ids' => [$replacement->faulty_equipment_id]])->assertOk()->assertSee('Linked replacement records');
    expect($preview->viewData('plan')['counts']['equipment_replacements'])->toBe(1);
    $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('equipment_replacements', 0);
    expect($spare->fresh()->status)->toBe('assigned');
    expect($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
});

test('selective stock item cleanup preserves other observations in a shared stocktake', function () {
    allowIsolatedDemoCleanup();
    app(DemoInventorySeeder::class)->run();
    $cable = Item::where('code', 'DEMO-CABLE')->sole();
    $toner = Item::where('code', 'DEMO-TONER')->sole();
    $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-items', 'ids' => [$cable->id]])->assertOk();
    $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stocktakes', 1);
    $this->assertDatabaseCount('stocktake_entries', 1);
    expect(StocktakeEntry::sole()->item_id)->toBe($toner->id);
    $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-items', 'ids' => [$toner->id]])->assertOk();
    $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stocktakes', 0);
    $this->assertDatabaseCount('stocktake_entries', 0);
});

test('misconfigured demo connection refuses working and other database names before opening a transaction', function (string $name) {
    app()->detectEnvironment(fn () => 'local');
    config(['database.connections.demo' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => $name, 'username' => 'unused', 'password' => '', 'url' => null]]);
    $this->withSession(['_token' => 'isolated-misconfiguration-check'])->withHeader('X-CSRF-TOKEN', 'isolated-misconfiguration-check');
    DB::setDefaultConnection('demo');
    try {
        $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertForbidden();
        $this->post(route('demo-data.store'), ['token' => 'anything', 'confirmation' => 'DEMO'])->assertForbidden();
    } finally {
        DB::purge('demo');
        DB::setDefaultConnection('sqlite');
    }
    $this->assertDatabaseCount('users', 1);
})->with(['inventory_management', 'helpdesk', 'unmarked_database']);

test('returning to a demo preview safely reopens controls without repeating a mutation', function () {
    allowIsolatedDemoCleanup();
    Item::factory()->create();
    $this->get(route('demo-data.recover'))->assertOk()->assertSee('Clear demo data');
    $this->assertDatabaseCount('items', 1);
});
