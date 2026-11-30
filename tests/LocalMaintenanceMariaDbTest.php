<?php

use App\InventoryPurger;
use App\LocalMaintenance;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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
    $worker = null;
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
        $this->get('/local-maintenance')->assertNotFound();
        $token = $operations->seal($actor, [...$purger->plan('items', [$item->id]), 'grant' => $maintenance->assertSafe()]);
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
        $clear = $operations->open($actor, $operations->seal($actor, [...$purger->plan(null, []), 'grant' => $maintenance->assertSafe()]));
        $purger->perform($actor, $clear, $operations, $maintenance);
        foreach (array_keys(InventoryPurger::LABELS) as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 2);
        Item::factory()->create(['code' => 'REPLAY-SURVIVES']);
        expect($purger->perform($actor, $clear, $operations, $maintenance)['replayed'])->toBeTrue();
        $this->assertDatabaseCount('items', 1);
        // Real foreign keys: removing a replacement association leaves the other unit assigned.
        $replacement = EquipmentReplacement::factory()->create(['user_id' => $actor->id]);
        $spare = $replacement->spareEquipment;
        $scope = $operations->open($actor, $operations->seal($actor, [...$purger->plan('equipment', [$replacement->faulty_equipment_id]), 'grant' => $maintenance->assertSafe()]));
        $purger->perform($actor, $scope, $operations, $maintenance);
        expect($spare->fresh()->status)->toBe('assigned');
        $this->assertDatabaseCount('equipment_replacements', 0);
    } finally {
        foreach ([$worker] as $process) {
            if ($process !== null && $process->isRunning()) {
                $process->stop();
            }
        }
        File::delete($maintenance->path());
        DB::purge('mysql');
        $observer->statement('DROP DATABASE inventory_management');
        DB::purge('admin');
    }
})->group('mariadb');
