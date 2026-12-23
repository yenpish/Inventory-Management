<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StocktakeEntry;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('isolated SQLite browser fixture shows empty and populated interface states', function () {
    if (getenv('INVENTORY_INTERFACE_BROWSER') !== '1') {
        $this->markTestSkipped('Opt in for the disposable UI browser fixture.');
    }
    $prefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory-interface-'.bin2hex(random_bytes(12));
    $database = $prefix.'.sqlite';
    touch($database);
    DB::purge();
    config(['database.default' => 'sqlite', 'database.connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]], 'session.driver' => 'array', 'cache.default' => 'array']);
    expect(DB::connection()->getDriverName())->toBe('sqlite')->and(DB::connection()->getDatabaseName())->toBe($database);
    $server = null;
    try {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['email' => 'browser-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'viewer-review@example.test', 'password' => 'password']);
        $server = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--tries=0', '--no-reload', '--no-interaction', '--no-ansi'], base_path(), ['APP_ENV' => 'local', 'APP_URL' => 'http://127.0.0.1:8010', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => $prefix.'.config.php', 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'sqlite', 'SESSION_COOKIE' => 'inventory_interface_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false'], timeout: 1200);
        $server->start();
        expect($server->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, 'http://127.0.0.1:8010')))->toBeTrue();
        fwrite(STDOUT, 'INTERFACE_READY PREFIX='.$prefix."\n");
        $deadline = microtime(true) + 1100;
        while (! is_file($prefix.'.populate') && ! is_file($prefix.'.abort') && microtime(true) < $deadline) {
            $server->getIncrementalOutput();
            $server->getIncrementalErrorOutput();
            usleep(100000);
        }
        if (is_file($prefix.'.abort')) {
            $this->markTestSkipped('Browser review aborted. No visual verification is claimed.');
        }
        expect(is_file($prefix.'.populate'))->toBeTrue();
        $location = Location::factory()->create(['code' => 'DEMO-BRANCH', 'name' => 'Fictional branch']);
        Location::factory()->create(['code' => 'DEMO-EMPTY', 'name' => 'Fictional empty room', 'parent_id' => $location->id]);
        $paper = Item::factory()->create(['tracking_type' => 'stock', 'name' => 'Fictional A4 paper', 'code' => 'DEMO-PAPER', 'unit_of_measure' => 'ream']);
        app(StockManager::class)->receive($paper, $location, '7', $actor, "Fictional delivery\nThree boxes checked.", '0000123456');
        $balance = $paper->stockBalances()->sole();
        $balance->minimum_quantity = '10';
        $balance->save();
        $asset = Item::factory()->create(['tracking_type' => 'asset', 'code' => 'DEMO-LAPTOP', 'name' => str_repeat('Fictional long office laptop ', 3)]);
        foreach (['available', 'assigned', 'maintenance', 'retired', 'archived', 'deleted'] as $state) {
            $unit = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $location->id, 'asset_tag' => 'DEMO-'.strtoupper($state), 'serial_number' => 'DEMO-SERIAL-'.strtoupper($state), 'brand' => 'FictionalBrand', 'model' => 'Office 14', 'status' => in_array($state, ['maintenance', 'retired'], true) ? $state : 'available']);
            if ($state === 'assigned') {
                app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional Amina', null, $actor);
            }
            if (in_array($state, ['archived', 'deleted'], true)) {
                $unit->delete();
            }
            if ($state === 'deleted') {
                $unit->removed_at = now();
                $unit->save();
            }
        }
        StockBalance::factory()->create(['location_id' => $location->id, 'quantity' => '2', 'minimum_quantity' => null]);
        StocktakeEntry::factory()->create();
        $this->actingAs($actor);
        foreach (['balances.export' => '.stock.xlsx', 'movements.export' => '.history.xlsx'] as $route => $suffix) {
            file_put_contents($prefix.$suffix, $this->get(route($route, ['format' => 'xlsx']))->assertOk()->streamedContent());
        }
        $snapshot = fn (): string => hash('sha256', json_encode(collect(['item_categories', 'items', 'locations', 'equipment', 'equipment_assignments', 'equipment_events', 'equipment_replacements', 'stock_balances', 'stock_movements', 'stock_counts', 'stocktakes', 'stocktake_entries', 'record_operations'])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])->all(), JSON_THROW_ON_ERROR));
        $beforeReview = $snapshot();
        fwrite(STDOUT, "INTERFACE_POPULATED\n");
        while (! is_file($prefix.'.done') && ! is_file($prefix.'.abort') && microtime(true) < $deadline) {
            $server->getIncrementalOutput();
            $server->getIncrementalErrorOutput();
            usleep(100000);
        }
        if (is_file($prefix.'.abort')) {
            $this->markTestSkipped('Browser review aborted. No complete visual verification is claimed.');
        }
        expect(is_file($prefix.'.done'))->toBeTrue();
        expect($snapshot())->toBe($beforeReview);
        expect($paper->stockBalances()->sole()->quantity)->toBe('7.0000');
        expect(Equipment::where('asset_tag', 'DEMO-ASSIGNED')->sole()->currentAssignment()->exists())->toBeTrue();
    } finally {
        if ($server !== null && $server->isRunning()) {
            $server->stop();
        }
        DB::purge('sqlite');
        foreach (['.sqlite', '.sqlite-journal', '.sqlite-wal', '.sqlite-shm', '.populate', '.done', '.abort', '.stock.xlsx', '.history.xlsx'] as $suffix) {
            if (is_file($prefix.$suffix)) {
                unlink($prefix.$suffix);
            }
        }
    }
});
