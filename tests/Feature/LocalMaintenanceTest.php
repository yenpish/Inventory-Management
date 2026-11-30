<?php

use App\DemoWorkspace;
use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\InventoryPurger;
use App\LocalMaintenance;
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
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

function allowIsolatedLocalMaintenance(): void
{
    $guard = Mockery::mock(LocalMaintenance::class)->makePartial();
    $identity = ['database' => ':memory:', 'connection' => 'sqlite', 'host' => 'isolated-test', 'port' => 0, 'nonce' => 'test-only'];
    $guard->shouldReceive('identity', 'assertSafe')->andReturn($identity);
    $guard->shouldReceive('candidate')->andReturn(false);
    $guard->shouldReceive('withLock')->andReturnUsing(fn (Closure $operation): mixed => $operation());
    app()->instance(LocalMaintenance::class, $guard);
}

function localPurgeScope(User $actor, ?string $kind, array $ids = []): array
{
    $operations = app(RecordBatchManager::class);
    $plan = app(InventoryPurger::class)->plan($kind, $ids);

    return $operations->open($actor, $operations->seal($actor, [...$plan, 'grant' => app(LocalMaintenance::class)->assertSafe()]));
}

function performLocalPurge(User $actor, array $scope): array
{
    return app(InventoryPurger::class)->perform($actor, $scope, app(RecordBatchManager::class), app(LocalMaintenance::class));
}

test('local controls are absent and an unsafe sqlite maintenance service refuses mutation', function () {
    $item = Item::factory()->create();
    expect(fn () => app(LocalMaintenance::class)->assertSafe())->toThrow(HttpException::class);
    foreach (['/local-maintenance', '/local-maintenance/preview', '/local-maintenance/export'] as $path) {
        $this->get($path)->assertNotFound();
        $this->post($path, [])->assertNotFound();
    }
    expect($item->fresh())->not->toBeNull();
});

test('developer equipment purge removes history keys and replacement links while preserving counterpart custody', function () {
    allowIsolatedLocalMaintenance();
    $replacement = EquipmentReplacement::factory()->create();
    $spare = $replacement->spareEquipment;
    $scope = localPurgeScope($this->admin, 'equipment', [$replacement->faulty_equipment_id]);
    expect($scope['counterparts'])->toContain($spare->asset_tag);
    performLocalPurge($this->admin, $scope);
    expect(Equipment::withTrashed()->find($replacement->faulty_equipment_id))->toBeNull();
    expect($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
    expect($spare->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->assertDatabaseCount('equipment_assignments', 1);
    expect(performLocalPurge($this->admin, $scope)['replayed'])->toBeTrue();
});

test('developer bulk purge removes selected stock histories and leaves unrelated stock intact', function () {
    allowIsolatedLocalMaintenance();
    $selected = Item::factory()->count(2)->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    $a = Location::factory()->create();
    $b = Location::factory()->create();
    $stock = app(StockManager::class);
    foreach ($selected as $item) {
        $stock->receive($item, $a, '10', $this->admin);
        $stock->transfer($item, $a, $b, '2', 'Fictional transfer', null, $this->admin, (string) Str::uuid());
        $stock->count($item, $a, '7', '8', '9', 'Fictional count', $this->admin, (string) Str::uuid());
    }
    $stock->receive($other, $a, '3.1250', $this->admin);
    performLocalPurge($this->admin, localPurgeScope($this->admin, 'items', $selected->modelKeys()));
    $this->assertDatabaseCount('stock_transfers', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 1);
    expect($other->stockBalances()->sole()->quantity)->toBe('3.1250');
});

test('explicit developer category and location purges include archived descendants and broader external histories', function () {
    allowIsolatedLocalMaintenance();
    $category = ItemCategory::factory()->create();
    $item = Item::factory()->create(['item_category_id' => $category->id, 'tracking_type' => 'stock']);
    $parent = Location::factory()->create();
    $child = Location::factory()->create(['parent_id' => $parent->id]);
    $outside = Location::factory()->create();
    app(StockManager::class)->receive($item, $child, '10', $this->admin);
    app(StockManager::class)->transfer($item, $child, $outside, '2', 'Fictional move', null, $this->admin, (string) Str::uuid());
    $unit = Equipment::factory()->create(['location_id' => $child->id]);
    app(EquipmentLifecycleManager::class)->record($unit, 'transfer', $outside, 'Fictional move', $this->admin, (string) Str::uuid());
    $scope = localPurgeScope($this->admin, 'locations', [$parent->id]);
    expect($scope['counts']['locations'])->toBe(2);
    expect($scope['reset_items'][0]['id'])->toBe($item->id);
    performLocalPurge($this->admin, $scope);
    expect($outside->fresh())->not->toBeNull();
    expect($item->fresh())->not->toBeNull();
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
    $this->assertDatabaseCount('stock_balances', 0);
    $item->delete();
    performLocalPurge($this->admin, localPurgeScope($this->admin, 'categories', [$category->id]));
    expect(Item::withTrashed()->find($item->id))->toBeNull();
    expect(ItemCategory::withTrashed()->find($category->id))->toBeNull();
});

test('selective developer purge retains partial stocktakes and removes empty sessions', function () {
    allowIsolatedLocalMaintenance();
    $demo = Mockery::mock(DemoWorkspace::class)->makePartial();
    $demo->shouldReceive('assertSafe')->andReturnNull();
    app()->instance(DemoWorkspace::class, $demo);
    app(DemoInventorySeeder::class)->run();
    foreach (['DEMO-CABLE', 'DEMO-TONER'] as $index => $code) {
        $item = Item::where('code', $code)->sole();
        performLocalPurge($this->admin, localPurgeScope($this->admin, 'items', [$item->id]));
        $this->assertDatabaseCount('stocktake_entries', $index === 0 ? 1 : 0);
        $this->assertDatabaseCount('stocktakes', $index === 0 ? 1 : 0);
    }
});

test('developer clear preserves users schema and replay protection after new records are added', function () {
    allowIsolatedLocalMaintenance();
    $unit = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $scope = localPurgeScope($this->admin, null);
    performLocalPurge($this->admin, $scope);
    foreach (array_keys(InventoryPurger::LABELS) as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('record_operations', 1);
    Item::factory()->create();
    expect(performLocalPurge($this->admin, $scope)['replayed'])->toBeTrue();
    $this->assertDatabaseCount('items', 1);
});

test('stale expired forged and cross purpose developer confirmations cannot delete', function () {
    allowIsolatedLocalMaintenance();
    $item = Item::factory()->create();
    $scope = localPurgeScope($this->admin, 'items', [$item->id]);
    $item->update(['name' => 'Changed after preview']);
    expect(fn () => performLocalPurge($this->admin, $scope))->toThrow(ValidationException::class);
    expect(fn () => app(InventoryPurger::class)->export($scope))->toThrow(ValidationException::class);
    expect(fn () => app(RecordBatchManager::class)->open($this->admin, 'forged'))->toThrow(ValidationException::class);
    $token = app(RecordBatchManager::class)->seal($this->admin, $scope);
    $this->travel(31)->minutes();
    expect(fn () => app(RecordBatchManager::class)->open($this->admin, $token))->toThrow(ValidationException::class);
    $this->travelBack();
    $token = app(RecordBatchManager::class)->seal($this->admin, $scope);
    $this->post(route('record-batches.store'), ['token' => $token])->assertUnprocessable();
    expect($item->fresh())->not->toBeNull();
});

test('affected data export excludes accounts and unselected units and preview is read only', function () {
    allowIsolatedLocalMaintenance();
    $selected = Equipment::factory()->create();
    $other = Equipment::factory()->create();
    $scope = localPurgeScope($this->admin, 'equipment', [$selected->id]);
    $data = app(InventoryPurger::class)->export($scope);
    expect($data['tables']['equipment'][0]->asset_tag)->toBe($selected->asset_tag);
    expect($data['tables'])->not->toHaveKey('users');
    expect(json_encode($data))->not->toContain($other->asset_tag)->not->toContain('password');
    $this->assertDatabaseCount('equipment', 2);
});

test('viewer cannot perform developer maintenance even through the service', function () {
    allowIsolatedLocalMaintenance();
    $item = Item::factory()->create();
    $scope = localPurgeScope($this->admin, 'items', [$item->id]);
    expect(fn () => performLocalPurge(User::factory()->create(), $scope))->toThrow(HttpException::class);
    expect($item->fresh())->not->toBeNull();
});

test('mid developer purge failure rolls back history and completion records', function () {
    allowIsolatedLocalMaintenance();
    $unit = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $scope = localPurgeScope($this->admin, 'equipment', [$unit->id]);
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, 'equipment_events')) {
            throw new RuntimeException('Simulated failure');
        }
    });
    expect(fn () => performLocalPurge($this->admin, $scope))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('equipment', 1);
    $this->assertDatabaseCount('equipment_assignments', 1);
    $this->assertDatabaseCount('equipment_submissions', 1);
    $this->assertDatabaseCount('record_operations', 0);
});

test('unsafe connection settings fail closed before connecting', function (string $database, string $host, string $environment) {
    app()->detectEnvironment(fn () => $environment);
    config(['database.default' => 'mysql', 'database.connections.mysql' => ['driver' => 'mysql', 'host' => $host, 'port' => 1, 'database' => $database, 'username' => 'unused', 'password' => '', 'url' => null]]);
    try {
        expect(fn () => app(LocalMaintenance::class)->identity())->toThrow(HttpException::class);
    } finally {
        DB::purge('mysql');
        DB::setDefaultConnection('sqlite');
    }
})->with([['helpdesk', '127.0.0.1', 'local'], ['other', '127.0.0.1', 'local'], ['inventory_management', 'remote.example.test', 'local'], ['inventory_management', '127.0.0.1', 'production']]);

test('enablement and purge commands refuse unattended activation or deletion', function () {
    allowIsolatedLocalMaintenance();
    config(['local-maintenance.enabled' => true]);
    $this->artisan('app:enable-local-maintenance', ['--no-interaction' => true])->assertFailed();
    $this->artisan('app:purge-inventory', ['administrator' => $this->admin->id, '--clear' => true, '--no-interaction' => true])->assertFailed();
});

test('developer clear requires correct typed operation and explicit history confirmation', function () {
    allowIsolatedLocalMaintenance();
    $item = Item::factory()->create();
    $this->artisan('app:purge-inventory', ['administrator' => $this->admin->id, '--clear' => true])
        ->expectsQuestion('Type CLEAR :memory:', 'wrong')->assertSuccessful();
    expect($item->fresh())->not->toBeNull();
    $this->artisan('app:purge-inventory', ['administrator' => $this->admin->id, '--clear' => true])
        ->expectsQuestion('Type CLEAR :memory:', 'CLEAR :memory:')->expectsConfirmation('Permanently erase all listed records and history?', 'no')->assertSuccessful();
    expect($item->fresh())->not->toBeNull();
    $this->artisan('app:purge-inventory', ['administrator' => $this->admin->id, '--clear' => true])
        ->expectsQuestion('Type CLEAR :memory:', 'CLEAR :memory:')->expectsConfirmation('Permanently erase all listed records and history?', 'yes')->assertSuccessful();
    $this->assertDatabaseCount('items', 0);
    $this->assertDatabaseCount('users', 1);
});
