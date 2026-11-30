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
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

function demoCleanupScope(User $actor, string $action, array $ids = []): array
{
    $operations = app(RecordBatchManager::class);

    return $operations->open($actor, $operations->seal($actor, app(DemoWorkspace::class)->plan($action, $ids)));
}

function performDemoCleanup(User $actor, array $scope): array
{
    return app(DemoWorkspace::class)->perform($actor, $scope, app(RecordBatchManager::class));
}

test('working sqlite and non demo services are refused and demo reset has no client route', function () {
    $item = Item::factory()->create();
    expect(fn () => app(DemoWorkspace::class)->assertSafe())->toThrow(HttpException::class);
    $this->get('/demo-data')->assertNotFound();
    $this->post('/demo-data/preview', ['action' => 'clear'])->assertNotFound();
    expect($item->fresh())->not->toBeNull();
});

test('whole demo cleanup preserves accounts schema and replay ledger through restore', function () {
    allowIsolatedDemoCleanup();
    app(DemoInventorySeeder::class)->run();
    $preview = demoCleanupScope($this->admin, 'clear');
    $data = $preview;
    performDemoCleanup($this->admin, $data);
    foreach (['equipment_replacements', 'stocktakes', 'stocktake_entries', 'items', 'locations', 'item_categories', 'stock_movements', 'stock_counts', 'stock_transfers', 'stock_balances', 'equipment', 'equipment_events', 'equipment_assignments', 'equipment_submissions'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('record_operations', 3);
    $restore = demoCleanupScope($this->admin, 'restore');
    performDemoCleanup($this->admin, $restore);
    $this->assertDatabaseCount('users', 1);
    expect(Item::where('code', 'DEMO-PAPER')->sole()->stockBalances()->sum('quantity'))->toEqual(14);
    expect(performDemoCleanup($this->admin, $data)['replayed'])->toBeTrue();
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
    $preview = demoCleanupScope($this->admin, 'reset-items', [$item->id]);
    expect($preview['counts']['stock_transfers'])->toBe(1);
    performDemoCleanup($this->admin, $preview);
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
    $preview = demoCleanupScope($this->admin, 'reset-equipment', [$unit->id]);
    performDemoCleanup($this->admin, $preview);
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
    expect($other->fresh())->not->toBeNull();
    foreach (['equipment_assignments', 'equipment_events', 'equipment_submissions'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

test('stale demo scopes forged tokens and viewers cannot remove data', function () {
    allowIsolatedDemoCleanup();
    $item = Item::factory()->create();
    $scope = demoCleanupScope($this->admin, 'clear');
    $item->update(['name' => 'Changed after review']);
    expect(fn () => performDemoCleanup($this->admin, $scope))->toThrow(ValidationException::class);
    expect(fn () => app(RecordBatchManager::class)->open($this->admin, 'forged'))->toThrow(ValidationException::class);
    expect(fn () => performDemoCleanup(User::factory()->create(), $scope))->toThrow(HttpException::class);
    expect($item->fresh())->not->toBeNull();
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
    $preview = demoCleanupScope($this->admin, 'reset-equipment', [$replacement->faulty_equipment_id]);
    expect($preview['counts']['equipment_replacements'])->toBe(1);
    performDemoCleanup($this->admin, $preview);
    $this->assertDatabaseCount('equipment_replacements', 0);
    expect($spare->fresh()->status)->toBe('assigned');
    expect($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
});

test('selective stock item cleanup preserves other observations in a shared stocktake', function () {
    allowIsolatedDemoCleanup();
    app(DemoInventorySeeder::class)->run();
    $cable = Item::where('code', 'DEMO-CABLE')->sole();
    $toner = Item::where('code', 'DEMO-TONER')->sole();
    $preview = demoCleanupScope($this->admin, 'reset-items', [$cable->id]);
    performDemoCleanup($this->admin, $preview);
    $this->assertDatabaseCount('stocktakes', 1);
    $this->assertDatabaseCount('stocktake_entries', 1);
    expect(StocktakeEntry::sole()->item_id)->toBe($toner->id);
    $preview = demoCleanupScope($this->admin, 'reset-items', [$toner->id]);
    performDemoCleanup($this->admin, $preview);
    $this->assertDatabaseCount('stocktakes', 0);
    $this->assertDatabaseCount('stocktake_entries', 0);
});

test('misconfigured demo connection refuses other databases before connecting', function (string $name) {
    app()->detectEnvironment(fn () => 'local');
    config(['database.connections.demo' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => $name, 'username' => 'unused', 'password' => '', 'url' => null]]);
    DB::setDefaultConnection('demo');
    try {
        expect(fn () => app(DemoWorkspace::class)->assertSafe())->toThrow(HttpException::class);
    } finally {
        DB::purge('demo');
        DB::setDefaultConnection('sqlite');
    }
    $this->assertDatabaseCount('users', 1);
})->with(['inventory_management', 'helpdesk', 'unmarked_database']);

test('removed demo preview routes cannot repeat mutations', function () {
    allowIsolatedDemoCleanup();
    Item::factory()->create();
    $this->get('/demo-data/preview')->assertNotFound();
    $this->assertDatabaseCount('items', 1);
});
