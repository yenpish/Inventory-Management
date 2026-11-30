<?php

use App\InventoryPurger;
use App\LocalMaintenance;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('local maintenance verifies actual server identity foreign keys advisory locking and safe replay on disposable MariaDB', function () {
    if (getenv('INVENTORY_LOCAL_CLEANUP_VERIFY') !== '1' || getenv('DB_PORT') !== '3311') {
        $this->markTestSkipped('Requires the separately initialised disposable MariaDB server on port 3311.');
    }
    app()->detectEnvironment(fn () => 'local');
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    $source = [...$source, 'host' => '127.0.0.1', 'port' => 3311, 'database' => 'inventory_management', 'url' => null];
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source, 'admin' => [...$source, 'database' => '']], 'local-maintenance.enabled' => true, 'session.driver' => 'array', 'cache.default' => 'array']);
    $observer = DB::connection('admin');
    $server = $observer->selectOne('SELECT DATABASE() AS name, @@datadir AS directory, @@port AS port');
    if ($server->name !== null || (int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
        throw new RuntimeException('Refusing: not the separately initialised disposable server.');
    }
    $maintenance = app(LocalMaintenance::class);
    if (File::exists($maintenance->path())) {
        throw new RuntimeException('Refusing to overwrite an existing local enablement grant.');
    }
    $exists = $observer->selectOne("SELECT COUNT(*) AS total FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'inventory_management'")->total;
    if ($exists) {
        throw new RuntimeException('Disposable working-name database must not already exist.');
    }
    $observer->statement('CREATE DATABASE inventory_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $worker = $browser = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory-local-maintenance-browser.done';
    try {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $identity = $maintenance->identity();
        expect($identity['database'])->toBe('inventory_management')->and($identity['port'])->toBe(3311);
        expect(fn () => $maintenance->assertSafe())->toThrow(HttpException::class);
        $maintenance->enable($identity);
        $originalGrant = File::get($maintenance->path());
        File::put($maintenance->path(), 'invalid-grant');
        expect(fn () => $maintenance->assertSafe())->toThrow(HttpException::class);
        $changedGrant = json_decode(Crypt::decryptString($originalGrant), true, flags: JSON_THROW_ON_ERROR);
        $changedGrant['identity']['project'] .= '-other-clone';
        File::put($maintenance->path(), Crypt::encryptString(json_encode($changedGrant, JSON_THROW_ON_ERROR)));
        expect(fn () => $maintenance->assertSafe())->toThrow(HttpException::class);
        File::put($maintenance->path(), $originalGrant);
        $this->travel(9)->hours();
        expect(fn () => $maintenance->assertSafe())->toThrow(HttpException::class);
        $this->travelBack();
        $maintenance->assertSafe();
        $actor = User::factory()->administrator()->create(['email' => 'browser-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'viewer-review@example.test', 'password' => 'password']);
        $this->actingAs($actor)->withSession(['_token' => 'disposable-local-csrf'])->withHeader('X-CSRF-TOKEN', 'disposable-local-csrf');
        $operations = app(RecordBatchManager::class);
        $purger = app(InventoryPurger::class);
        $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'REVIEW-PAPER', 'name' => 'Fictional paper']);
        $location = Location::factory()->create(['code' => 'REVIEW-HQ', 'name' => 'Fictional HQ']);
        app(StockManager::class)->receive($item, $location, '10.1250', $actor);
        $preview = $this->post(route('local-maintenance.preview'), ['action' => 'purge', 'kind' => 'items', 'ids' => [$item->id]])->assertOk();
        $token = $preview->viewData('token');
        $scope = $operations->open($actor, $token);
        // Hold the same mutex as HTTP writes, then change stock while a second connection waits to purge.
        $maintenance->withLock(function () use (&$worker, $actor, $token, $item, $location, $observer): void {
            $worker = new Process([PHP_BINARY, base_path('tests/LocalMaintenanceWorker.php'), (string) $actor->id, $token], base_path(), timeout: 30);
            $worker->start();
            $output = '';
            expect($worker->waitUntil(function (string $type, string $chunk) use (&$output): bool {
                $output .= $chunk;

                return preg_match('/READY:([0-9]+)/', $output) === 1;
            }))->toBeTrue();
            preg_match('/READY:([0-9]+)/', $output, $match);
            $waiting = false;
            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline) {
                $row = $observer->selectOne('SELECT STATE FROM information_schema.PROCESSLIST WHERE ID = ?', [$match[1]]);
                $waiting = $row !== null && str_contains(strtolower($row->STATE), 'lock');
                if ($waiting) {
                    break;
                }
                usleep(20000);
            }
            expect($waiting)->toBeTrue();
            app(StockManager::class)->receive($item, $location, '1', $actor);
        });
        expect($worker->wait())->toBe(2)->and($worker->getOutput())->toContain('changed after review');
        expect($item->stockBalances()->sole()->quantity)->toBe('11.1250');
        $preview = $this->post(route('local-maintenance.preview'), ['action' => 'clear'])->assertOk();
        $clear = ['token' => $preview->viewData('token'), 'confirmation' => 'inventory_management', 'history' => '1'];
        $this->post(route('local-maintenance.store'), $clear)->assertSessionHasNoErrors();
        foreach (array_keys(InventoryPurger::LABELS) as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 2);
        Item::factory()->create(['code' => 'REPLAY-SURVIVES']);
        $this->post(route('local-maintenance.store'), $clear)->assertSessionHas('status', 'Already completed. Nothing changed.');
        $this->assertDatabaseCount('items', 1);
        // Real foreign keys: removing a replacement association leaves the other unit assigned.
        $replacement = EquipmentReplacement::factory()->create(['user_id' => $actor->id]);
        $spare = $replacement->spareEquipment;
        $preview = $this->post(route('local-maintenance.preview'), ['action' => 'purge', 'kind' => 'equipment', 'ids' => [$replacement->faulty_equipment_id]])->assertOk();
        $this->post(route('local-maintenance.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'PURGE inventory_management', 'history' => '1'])->assertSessionHasNoErrors();
        expect($spare->fresh()->status)->toBe('assigned');
        $this->assertDatabaseCount('equipment_replacements', 0);
        if (getenv('INVENTORY_LOCAL_CLEANUP_BROWSER') === '1') {
            EquipmentReplacement::factory()->create(['user_id' => $actor->id, 'faulty_equipment_id' => Equipment::factory()->create(['asset_tag' => 'REVIEW-LAPTOP'])->id]);
            $location = Location::factory()->create(['code' => 'BROWSER-HQ', 'name' => 'Fictional review office']);
            foreach (['BULK-PAPER', 'BULK-CABLE'] as $code) {
                $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => $code, 'name' => 'Fictional '.$code]);
                app(StockManager::class)->receive($item, $location, '10.5', $actor);
                app(StockManager::class)->count($item, $location, '9.5', '10.5', '5', 'Fictional review count', $actor, (string) Str::uuid());
            }
            if (File::exists($done)) {
                File::delete($done);
            }
            $browser = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'inventory_management', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3311', 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/inventory-local-browser.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'mysql', 'SESSION_COOKIE' => 'inventory_local_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'true', 'APP_URL' => 'http://127.0.0.1:8010'], timeout: 1800);
            $browser->start();
            expect($browser->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
            fwrite(STDOUT, 'LOCAL_BROWSER_READY DONE_FILE='.$done."\n");
            $deadline = microtime(true) + 1700;
            while (! File::exists($done) && microtime(true) < $deadline) {
                usleep(100000);
            }
            expect(File::exists($done))->toBeTrue();
            foreach (array_keys(InventoryPurger::LABELS) as $table) {
                $this->assertDatabaseCount($table, 0);
            }
            $this->assertDatabaseCount('users', 2);
        }
    } finally {
        foreach ([$worker, $browser] as $process) {
            if ($process !== null && $process->isRunning()) {
                $process->stop();
            }
        }
        File::delete([$maintenance->path(), $done]);
        DB::purge('mysql');
        $observer->statement('DROP DATABASE inventory_management');
        DB::purge('admin');
    }
})->group('mariadb');
