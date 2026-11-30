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

function localPurgePayload($test, ?string $kind, array $ids = []): array
{
    $preview = $test->post(route('local-maintenance.preview'), ['action' => $kind === null ? 'clear' : 'purge', 'kind' => $kind, 'ids' => $ids])->assertOk();

    return ['token' => $preview->viewData('token'), 'confirmation' => $kind === null ? ':memory:' : 'PURGE :memory:', 'history' => '1'];
}

test('local controls refuse sqlite before any operational mutation', function () {
    $item = Item::factory()->create();
    foreach (['local-maintenance.preview', 'local-maintenance.store', 'local-maintenance.export'] as $route) {
        $this->post(route($route), ['action' => 'clear'])->assertForbidden();
    }
    $this->get(route('local-maintenance.index'))->assertForbidden();
    expect($item->fresh())->not->toBeNull();
});

test('a used equipment purge removes history keys and replacement links while preserving counterpart custody', function () {
    allowIsolatedLocalMaintenance();
    $replacement = EquipmentReplacement::factory()->create();
    $spare = $replacement->spareEquipment;
    $data = localPurgePayload($this, 'equipment', [$replacement->faulty_equipment_id]);
    $scope = app(RecordBatchManager::class)->open($this->admin, $data['token']);
    expect($scope['counterparts'])->toContain($spare->asset_tag);
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
    expect(Equipment::withTrashed()->find($replacement->faulty_equipment_id))->toBeNull();
    expect($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
    expect($spare->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->assertDatabaseCount('equipment_assignments', 1);
    $this->post(route('local-maintenance.store'), $data)->assertSessionHas('status', 'Already completed. Nothing changed.');
});

test('bulk purge removes selected used stock scenarios and leaves an unrelated stock balance intact', function () {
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
    $data = localPurgePayload($this, 'items', $selected->modelKeys());
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stock_transfers', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 1);
    expect($other->stockBalances()->sole()->quantity)->toBe('3.1250');
    expect(Item::withTrashed()->whereKey($selected->modelKeys())->count())->toBe(0);
});

test('category purge expands archived items and location purge expands descendants and complete external histories', function () {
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
    $data = localPurgePayload($this, 'locations', [$parent->id]);
    $scope = app(RecordBatchManager::class)->open($this->admin, $data['token']);
    expect($scope['counts']['locations'])->toBe(2);
    expect($scope['reset_items'][0]['id'])->toBe($item->id);
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
    expect($outside->fresh())->not->toBeNull();
    expect($item->fresh())->not->toBeNull();
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
    $this->assertDatabaseCount('stock_balances', 0);
    $item->delete();
    $data = localPurgePayload($this, 'categories', [$category->id]);
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
    expect(Item::withTrashed()->find($item->id))->toBeNull();
    expect(ItemCategory::withTrashed()->find($category->id))->toBeNull();
});

test('selective local purge retains partial stocktakes and removes an empty session', function () {
    allowIsolatedLocalMaintenance();
    $demo = Mockery::mock(DemoWorkspace::class)->makePartial();
    $demo->shouldReceive('assertSafe')->andReturnNull();
    app()->instance(DemoWorkspace::class, $demo);
    app(DemoInventorySeeder::class)->run();
    foreach (['DEMO-CABLE', 'DEMO-TONER'] as $index => $code) {
        $item = Item::where('code', $code)->sole();
        $data = localPurgePayload($this, 'items', [$item->id]);
        $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stocktake_entries', $index === 0 ? 1 : 0);
        $this->assertDatabaseCount('stocktakes', $index === 0 ? 1 : 0);
    }
});

test('clear preserves users schema and replay ledger and an old clear cannot erase new records', function () {
    allowIsolatedLocalMaintenance();
    $unit = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $data = localPurgePayload($this, null);
    $this->post(route('local-maintenance.store'), [...$data, 'confirmation' => 'wrong'])->assertSessionHasErrors('confirmation');
    $this->post(route('local-maintenance.store'), [...$data, 'history' => '0'])->assertSessionHasErrors('history');
    $this->get(route('local-maintenance.recover'))->assertOk();
    expect($unit->fresh())->not->toBeNull();
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasNoErrors();
    foreach (array_keys(InventoryPurger::LABELS) as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('record_operations', 1);
    Item::factory()->create();
    $this->post(route('local-maintenance.store'), $data)->assertSessionHas('status', 'Already completed. Nothing changed.');
    $this->assertDatabaseCount('items', 1);
});

test('stale expired forged and cross purpose confirmations fail without deletion', function () {
    allowIsolatedLocalMaintenance();
    $item = Item::factory()->create();
    $data = localPurgePayload($this, 'items', [$item->id]);
    $item->update(['name' => 'Changed after preview']);
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasErrors('operation');
    $this->post(route('local-maintenance.export'), ['token' => $data['token']])->assertSessionHasErrors('operation');
    $this->post(route('local-maintenance.store'), [...$data, 'token' => 'forged'])->assertSessionHasErrors('operation');
    $data = localPurgePayload($this, 'items', [$item->id]);
    $this->travel(31)->minutes();
    $this->post(route('local-maintenance.store'), $data)->assertSessionHasErrors('operation');
    $this->travelBack();
    $token = app(RecordBatchManager::class)->seal($this->admin, ['purpose' => 'demo']);
    $this->post(route('local-maintenance.store'), [...$data, 'token' => $token])->assertUnprocessable();
    expect($item->fresh())->not->toBeNull();
});

test('export contains affected data only and preview cancellation makes no changes', function () {
    allowIsolatedLocalMaintenance();
    $selected = Equipment::factory()->create();
    $other = Equipment::factory()->create();
    $data = localPurgePayload($this, 'equipment', [$selected->id]);
    $download = $this->post(route('local-maintenance.export'), ['token' => $data['token']])->assertOk()->assertDownload('inventory-affected-data.json');
    expect($download->json('tables.equipment.0.asset_tag'))->toBe($selected->asset_tag);
    expect($download->json('tables'))->not->toHaveKey('users');
    expect($download->getContent())->not->toContain($other->asset_tag)->not->toContain('password');
    $this->get(route('equipment.index'))->assertOk();
    $this->assertDatabaseCount('equipment', 2);
});

test('viewer cannot access maintenance pages previews exports or mutations', function () {
    allowIsolatedLocalMaintenance();
    $this->actingAs(User::factory()->create());
    $this->get(route('local-maintenance.index'))->assertForbidden();
    foreach (['local-maintenance.preview', 'local-maintenance.store', 'local-maintenance.export'] as $route) {
        $this->post(route($route), [])->assertForbidden();
    }
});

test('mid purge failure rolls back history and operation completion', function () {
    allowIsolatedLocalMaintenance();
    $unit = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    $data = localPurgePayload($this, 'equipment', [$unit->id]);
    $scope = app(RecordBatchManager::class)->open($this->admin, $data['token']);
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, 'equipment_events')) {
            throw new RuntimeException('Simulated failure');
        }
    });
    expect(fn () => app(InventoryPurger::class)->perform($this->admin, $scope, app(RecordBatchManager::class), app(LocalMaintenance::class)))->toThrow(RuntimeException::class);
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

test('the enablement command refuses noninteractive activation', function () {
    allowIsolatedLocalMaintenance();
    config(['local-maintenance.enabled' => true]);
    $this->artisan('app:enable-local-maintenance', ['--no-interaction' => true])->assertFailed();
});
