<?php

use App\DemoWorkspace;
use App\EquipmentAssignmentManager;
use App\EquipmentReplacementManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\Stocktake;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use App\StocktakeManager;
use Database\Seeders\DemoInventorySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('disposable demo server verifies real cleanup guards atomicity replays and concurrent clears', function () {
    if (getenv('INVENTORY_DEMO_CLEANUP_VERIFY') !== '1' || getenv('DB_PORT') !== '3311') {
        $this->markTestSkipped('Requires a separately initialised temporary MariaDB instance on port 3311.');
    }
    app()->detectEnvironment(fn () => 'local');
    $source = (require base_path('config/database.php'))['connections']['demo'];
    $source['host'] = '127.0.0.1';
    $source['port'] = 3311;
    DB::purge();
    config(['database.default' => 'demo', 'database.connections' => ['admin' => [...$source, 'database' => ''], 'demo' => $source], 'session.driver' => 'array', 'cache.default' => 'array']);
    $observer = DB::connection('admin');
    $server = $observer->selectOne('SELECT DATABASE() AS name, @@datadir AS directory, @@port AS port');
    if ($server->name !== null || (int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
        throw new RuntimeException('Refusing: not the separately initialised disposable server.');
    }
    $workspace = app(DemoWorkspace::class);
    $workspace->assertSafe();
    $this->artisan('migrate', ['--database' => 'demo', '--no-interaction' => true])->assertSuccessful();
    $dates = DB::select("SELECT TABLE_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('stocktakes', 'equipment_replacements') AND COLUMN_NAME = 'completed_at'");
    expect($dates)->toHaveCount(2);
    foreach ($dates as $date) {
        expect($date->DATA_TYPE)->toBe('datetime')->and(strtolower($date->EXTRA))->not->toContain('on update');
    }
    $actor = User::where('is_admin', true)->firstOrFail();
    $actor->forceFill(['email' => 'browser-review@example.test', 'password' => 'password'])->save();
    $this->actingAs($actor)->withSession(['_token' => 'disposable-cleanup-csrf'])->withHeader('X-CSRF-TOKEN', 'disposable-cleanup-csrf');
    $accountCount = User::count();
    $operations = app(RecordBatchManager::class);
    $worker = $browser = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory-cleanup-browser.done';
    try {
        app()->detectEnvironment(fn () => 'production');
        $this->get(route('demo-data.index'))->assertForbidden();
        app()->detectEnvironment(fn () => 'local');
        DB::table('demo_environment')->delete();
        $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertForbidden();
        DB::table('demo_environment')->insert(['marker' => 'inventory-prototype-demo-v1']);
        $this->get(route('demo-data.index'))->assertOk()->assertSee('Clear demo data')->assertSee('Restore sample demo');
        $initial = $this->post(route('demo-data.preview'), ['action' => 'clear'])->assertOk();
        $clear = ['token' => $initial->viewData('token'), 'confirmation' => 'DEMO'];
        $this->post(route('demo-data.store'), $clear)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('items', 0);
        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('users', $accountCount);
        $restore = $this->post(route('demo-data.preview'), ['action' => 'restore'])->assertOk();
        $this->post(route('demo-data.store'), ['token' => $restore->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
        $this->post(route('demo-data.store'), $clear)->assertSessionHas('status', 'Already completed. Nothing changed.');
        $this->assertDatabaseCount('items', 7);
        $item = Item::where('code', 'DEMO-PAPER')->sole();
        $preview = $this->post(route('demo-data.preview'), ['action' => 'reset-items', 'ids' => [$item->id]])->assertOk();
        $this->post(route('demo-data.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'DEMO'])->assertSessionHasNoErrors();
        expect(DB::table('stock_transfers')->where('item_id', $item->id)->count())->toBe(0);
        expect(DB::table('stock_movements')->where('item_id', $item->id)->count())->toBe(0);
        expect(Item::where('code', 'DEMO-CABLE')->sole()->stockBalances()->sum('quantity'))->toBe('50.5000');
        // A completed clear is replayed after an actual observed cross-connection lock wait.
        $scope = $workspace->plan('clear');
        $token = $operations->seal($actor, $scope);
        $scope = $operations->open($actor, $token);
        DB::beginTransaction();
        $workspace->lock();
        $worker = new Process([PHP_BINARY, base_path('tests/RecordCleanupWorker.php'), (string) $actor->id, $token], base_path(), timeout: 30);
        $worker->start();
        $output = '';
        expect($worker->waitUntil(function (string $type, string $chunk) use (&$output): bool {
            $output .= $chunk;

            return preg_match('/READY:([0-9]+)/', $output) === 1;
        }))->toBeTrue();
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
        $workspace->perform($actor, $scope, $operations);
        DB::commit();
        expect($worker->wait())->toBe(0);
        expect($worker->getOutput())->toContain('"replayed":true');
        $this->assertDatabaseCount('items', 0);
        app(DemoInventorySeeder::class)->run();
        $otherActor = User::where('email', 'concurrent-admin@example.test')->first() ?? User::factory()->administrator()->create(['email' => 'concurrent-admin@example.test']);
        $cable = Item::where('code', 'DEMO-CABLE')->sole();
        $store = Location::where('code', 'DEMO-STORE')->sole();
        $stocktakeScope = app(StocktakeManager::class)->preview($store, [$cable->id => '37.25'], 'Concurrent storeroom check');
        $stocktakeToken = $operations->seal($actor, $stocktakeScope);
        $sessionsBefore = Stocktake::count();
        DB::beginTransaction();
        app(StockManager::class)->issue($cable, $store, '1', $otherActor);
        $worker = new Process([PHP_BINARY, base_path('tests/RecordCleanupWorker.php'), (string) $actor->id, $stocktakeToken], base_path(), timeout: 30);
        $worker->start();
        $output = '';
        expect($worker->waitUntil(function (string $type, string $chunk) use (&$output): bool {
            $output .= $chunk;

            return preg_match('/READY:([0-9]+)/', $output) === 1;
        }))->toBeTrue();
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
        expect($worker->wait())->toBe(2);
        expect($worker->getOutput())->toContain('changed after review');
        expect(Stocktake::count())->toBe($sessionsBefore);
        expect($cable->stockBalances()->where('location_id', $store->id)->sole()->quantity)->toBe('37.2500');
        $faulty = Equipment::where('asset_tag', 'DEMO-LT-003')->sole();
        $spare = Equipment::where('asset_tag', 'DEMO-LT-002')->sole();
        $repair = Location::where('code', 'DEMO-REPAIR')->sole();
        $replacementScope = app(EquipmentReplacementManager::class)->preview($faulty->id, $spare->id, $repair->id, $faulty->location_id, 'Concurrent fault', 'Concurrent replacement');
        $replacementToken = $operations->seal($actor, $replacementScope);
        $replacementsBefore = EquipmentReplacement::count();
        DB::beginTransaction();
        $claimed = app(EquipmentAssignmentManager::class)->assign($spare, 'Concurrent fictional recipient', null, $otherActor, (string) Str::uuid());
        $worker = new Process([PHP_BINARY, base_path('tests/RecordCleanupWorker.php'), (string) $actor->id, $replacementToken], base_path(), timeout: 30);
        $worker->start();
        $output = '';
        expect($worker->waitUntil(function (string $type, string $chunk) use (&$output): bool {
            $output .= $chunk;

            return preg_match('/READY:([0-9]+)/', $output) === 1;
        }))->toBeTrue();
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
        expect($worker->wait())->toBe(2);
        expect($worker->getOutput())->toContain('changed after review');
        expect(EquipmentReplacement::count())->toBe($replacementsBefore);
        expect($faulty->fresh()->status)->toBe('assigned');
        expect($faulty->fresh()->currentAssignment->recipient_name)->toBe('Fictional Daniel');
        app(EquipmentAssignmentManager::class)->returnEquipment($spare, $claimed, $actor, (string) Str::uuid());
        $category = ItemCategory::factory()->create(['code' => 'BROWSER-DELETE', 'name' => 'Unused review category']);
        ItemCategory::factory()->create(['code' => 'BROWSER-DELETE-2', 'name' => 'Second unused review category']);
        if (! User::where('email', 'viewer-review@example.test')->exists()) {
            User::factory()->create(['email' => 'viewer-review@example.test']);
        }
        if (getenv('INVENTORY_CLEANUP_BROWSER') === '1') {
            if (is_file($done)) {
                unlink($done);
            }
            $browser = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'DB_CONNECTION' => 'demo', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3311', 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/inventory-cleanup-browser.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'demo', 'SESSION_COOKIE' => 'inventory_cleanup_review', 'CACHE_STORE' => 'database', 'DB_CACHE_CONNECTION' => 'demo', 'APP_URL' => 'http://127.0.0.1:8010'], timeout: 720);
            $browser->start();
            expect($browser->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
            fwrite(STDOUT, 'BROWSER_READY DONE_FILE='.$done."\n");
            $deadline = microtime(true) + 600;
            while (! is_file($done) && microtime(true) < $deadline) {
                usleep(100000);
            }
            expect(is_file($done))->toBeTrue();
        }
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ([$worker, $browser] as $process) {
            if ($process !== null && $process->isRunning()) {
                $process->stop();
            }
        }
        if (is_file($done)) {
            unlink($done);
        }
        DB::purge('demo');
        DB::purge('admin');
    }
})->group('mariadb');
