<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('isolated MariaDB equipment registration preserves its initial event', function () {
    if (getenv('INVENTORY_EQUIPMENT_UX') !== '1' || getenv('DB_PORT') !== '3311') {
        $this->markTestSkipped('Requires a separate disposable MariaDB on port 3311.');
    }
    $database = 'inventory_equipment_ux_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    $source = [...$source, 'host' => '127.0.0.1', 'port' => 3311, 'database' => $database, 'url' => null, 'timezone' => '+00:00'];
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source, 'admin' => [...$source, 'database' => '']], 'session.driver' => 'array', 'cache.default' => 'array']);
    $observer = DB::connection('admin');
    $server = $observer->selectOne('SELECT DATABASE() AS name, @@datadir AS directory, @@port AS port');
    if ($server->name !== null || (int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
        throw new RuntimeException('Refusing non-disposable server.');
    }
    $observer->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $browser = $worker = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.$database.'.done';
    try {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['email' => 'browser-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'viewer-review@example.test', 'password' => 'password']);
        Item::factory()->create(['tracking_type' => 'asset', 'code' => 'DEMO-LAPTOP', 'name' => str_repeat('Fictional office laptop ', 4)]);
        Location::factory()->create(['code' => 'DEMO-HQ', 'name' => 'Fictional headquarters']);
        Location::factory()->create(['code' => 'DEMO-BRANCH', 'name' => 'Fictional branch']);
        if (getenv('INVENTORY_EQUIPMENT_BROWSER') === 'tracking') {
            $place = Location::where('code', 'DEMO-BRANCH')->sole();
            $stock = app(StockManager::class);
            $paper = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'DEMO-PAPER', 'name' => 'Fictional A4 paper', 'unit_of_measure' => 'ream']);
            $stock->receive($paper, $place, '12', $actor);
            $stock->count($paper, $place, '4.25', '12', '10', 'Fictional physical count', $actor, (string) Str::uuid());
            Equipment::factory()->count(24)->create(['item_id' => Item::where('code', 'DEMO-LAPTOP')->sole()->id, 'location_id' => $place->id]);
            Equipment::factory()->create(['asset_tag' => 'DEMO-MAINTENANCE', 'item_id' => Item::where('code', 'DEMO-LAPTOP')->sole()->id, 'location_id' => $place->id, 'status' => 'maintenance']);
        }
        if (in_array(getenv('INVENTORY_EQUIPMENT_BROWSER'), ['1', 'tracking'], true)) {
            $browser = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'APP_URL' => 'http://127.0.0.1:8010', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3311', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/'.$database.'.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'mysql', 'SESSION_COOKIE' => 'inventory_equipment_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false'], timeout: 1200);
            $browser->start();
            expect($browser->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
            fwrite(STDOUT, 'BROWSER_READY DONE_FILE='.$done."\n");
            $deadline = microtime(true) + 1100;
            while (! is_file($done) && microtime(true) < $deadline) {
                usleep(100000);
            }
            expect(is_file($done))->toBeTrue();
            $unit = Equipment::where('asset_tag', 'USE-01')->sole();
            expect($unit->events()->where('action', 'registered')->count())->toBe(1);
            expect($unit->assignments()->count())->toBeGreaterThanOrEqual(1);
            if (getenv('INVENTORY_EQUIPMENT_BROWSER') === 'tracking') {
                expect(Item::where('code', 'DEMO-PAPER')->sole()->stockBalances()->sole()->quantity)->toBe('10.0000');
            }
        } else {
            $this->actingAs($actor)->post(route('equipment.store'), ['item_id' => Item::sole()->id, 'location_id' => Location::first()->id, 'asset_tag' => 'USE-01', 'brand' => 'Fictional', 'model' => 'Laptop', 'status' => 'available'])->assertSessionHasNoErrors();
            $unit = Equipment::sole();
            expect($unit->events()->sole()->action)->toBe('registered');
            $manager = app(EquipmentAssignmentManager::class);
            $assignment = $manager->assign($unit, 'Fictional Amina', null, $actor);
            $page = $this->get(route('equipment.actions.create', [$unit, 'return-repair']))->assertOk();
            $payload = ['token' => $page->viewData('token'), 'submission_key' => $page->viewData('submissionKey'), 'reason' => 'Fictional keyboard fault'];
            $inactive = Location::factory()->create(['is_active' => false]);
            $this->post(route('equipment.actions.store', [$unit, 'return-repair']), [...$payload, 'location_id' => $inactive->id])->assertSessionHasErrors('location_id');
            expect($assignment->fresh()->returned_at)->toBeNull()->and($unit->fresh()->status)->toBe('assigned');
            DB::beginTransaction();
            $manager->returnEquipment($unit, $assignment, $actor);
            $worker = new Process([PHP_BINARY, base_path('tests/ReturnForRepairWorker.php'), $database, (string) $actor->id, $payload['token']], base_path(), timeout: 30);
            $worker->start();
            expect($worker->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, 'READY:')))->toBeTrue();
            $waiting = false;
            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline) {
                $waiting = (int) $observer->selectOne("SELECT COUNT(*) AS total FROM information_schema.INNODB_TRX WHERE trx_state = 'LOCK WAIT'")->total > 0;
                if ($waiting) {
                    break;
                }
                usleep(20000);
            }
            expect($waiting)->toBeTrue();
            DB::commit();
            expect($worker->wait())->toBe(2)->and($worker->getOutput())->toContain('Equipment or assignment changed');
            expect($unit->fresh()->status)->toBe('available');
            expect($unit->events()->where('action', 'repair')->count())->toBe(0);
            $manager->assign($unit->fresh(), 'Fictional Tan', null, $actor);
            $page = $this->get(route('equipment.actions.create', [$unit, 'return-repair']))->assertOk();
            $payload['token'] = $page->viewData('token');
            $this->post(route('equipment.actions.store', [$unit, 'return-repair']), $payload)->assertSessionHasNoErrors();
            $this->post(route('equipment.actions.store', [$unit, 'return-repair']), $payload)->assertSessionHasNoErrors();
            expect($unit->fresh()->status)->toBe('maintenance')->and($unit->currentAssignment()->exists())->toBeFalse();
            expect($unit->events()->where('action', 'repair')->count())->toBe(1);
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($worker !== null && $worker->isRunning()) {
            $worker->stop();
        }
        if ($browser !== null && $browser->isRunning()) {
            $browser->stop();
        }
        if (is_file($done)) {
            unlink($done);
        }
        DB::purge('mysql');
        $observer->statement('DROP DATABASE `'.$database.'`');
        DB::purge('admin');
    }
})->group('mariadb');
