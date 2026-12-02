<?php

use App\DeletedRecordManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use App\StocktakeManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('company deletion preserves actual MariaDB relationships and rejects concurrent stale scopes', function () {
    if (getenv('INVENTORY_DELETE_VERIFY') !== '1' || getenv('DB_PORT') !== '3311') {
        $this->markTestSkipped('Requires a separately initialised disposable MariaDB on port 3311.');
    }
    $database = 'inventory_delete_verify_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    $source = [...$source, 'host' => '127.0.0.1', 'port' => 3311, 'database' => $database, 'url' => null];
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source, 'admin' => [...$source, 'database' => '']], 'local-maintenance.enabled' => false, 'session.driver' => 'array', 'cache.default' => 'array']);
    $observer = DB::connection('admin');
    $server = $observer->selectOne('SELECT DATABASE() AS name, @@datadir AS directory, @@port AS port');
    if ($server->name !== null || (int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
        throw new RuntimeException('Refusing: not the separately initialised disposable server.');
    }
    $observer->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $worker = $browser = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.$database.'.done';
    try {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['name' => 'Fictional administrator', 'email' => 'browser-review@example.test', 'password' => 'password']);
        $otherActor = User::factory()->administrator()->create();
        User::factory()->create(['name' => 'Fictional viewer', 'email' => 'viewer-review@example.test', 'password' => 'password']);
        $operations = app(RecordBatchManager::class);
        $stock = app(StockManager::class);
        $location = Location::factory()->create(['name' => 'Fictional office', 'code' => 'REVIEW-HQ']);
        $item = Item::factory()->create(['tracking_type' => 'stock']);
        $stock->receive($item, $location, '10', $actor);
        $review = $operations->review($actor, 'items', [$item->id], 'delete');
        DB::beginTransaction();
        $stock->receive($item, $location, '1.125', $actor);
        $worker = new Process([PHP_BINARY, base_path('tests/RecordDeletionWorker.php'), $database, (string) $actor->id, $review['token']], base_path(), timeout: 30);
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
        expect($worker->wait())->toBe(2)->and($worker->getOutput())->toContain('Records changed. Open the confirmation again.');
        expect($item->stockBalances()->sole()->quantity)->toBe('11.1250');
        $this->assertDatabaseCount('stock_movements', 2);
        // Two deletions sharing a stocktake header must not leave an empty session or lose the surviving line.
        $second = Item::factory()->create(['tracking_type' => 'stock']);
        $stock->receive($second, $location, '5', $actor);
        $sessionScope = app(StocktakeManager::class)->preview($location, [$item->id => '11', $second->id => '4'], 'Fictional shared count');
        $sessionScope = $operations->open($actor, $operations->seal($actor, $sessionScope));
        app(StocktakeManager::class)->confirm($actor, $sessionScope);
        $trash = $operations->review($actor, 'items', [$item->id, $second->id], 'delete');
        $operations->confirm($actor, $operations->open($actor, $trash['token']));
        $deleted = app(DeletedRecordManager::class);
        $firstReview = $deleted->review($actor, ['items:'.$item->id], 'permanent', $operations);
        $secondReview = $deleted->review($otherActor, ['items:'.$second->id], 'permanent', $operations);
        DB::beginTransaction();
        $deleted->confirm($actor, $operations->open($actor, $firstReview['token']), $operations);
        $worker = new Process([PHP_BINARY, base_path('tests/RecordDeletionWorker.php'), $database, (string) $otherActor->id, $secondReview['token']], base_path(), timeout: 30);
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
        expect($worker->wait())->toBe(2)->and($worker->getOutput())->toContain('Records changed. Open the confirmation again.');
        $this->assertDatabaseCount('stocktakes', 1);
        $this->assertDatabaseCount('stocktake_entries', 1);
        expect(Stocktake::sole()->entries()->sole()->item_id)->toBe($second->id);
        $review = $deleted->review($otherActor, ['items:'.$second->id], 'permanent', $operations);
        $scope = $operations->open($otherActor, $review['token']);
        $deleted->confirm($otherActor, $scope, $operations);
        $this->assertDatabaseCount('stocktakes', 0);
        $this->assertDatabaseCount('stocktake_entries', 0);
        Item::factory()->create(['code' => 'REPLAY-SURVIVES']);
        expect($deleted->confirm($otherActor, $scope, $operations)['replayed'])->toBeTrue();
        $this->assertDatabaseCount('items', 1);
        $replacement = EquipmentReplacement::factory()->create(['user_id' => $actor->id]);
        $spare = $replacement->spareEquipment;
        $review = $operations->review($actor, 'equipment', [$replacement->faulty_equipment_id], 'delete');
        $operations->confirm($actor, $operations->open($actor, $review['token']));
        $review = $deleted->review($actor, ['equipment:'.$replacement->faulty_equipment_id], 'permanent', $operations);
        $deleted->confirm($actor, $operations->open($actor, $review['token']), $operations);
        expect($spare->fresh()->status)->toBe('assigned');
        $this->assertDatabaseCount('equipment_replacements', 0);
        $this->assertDatabaseCount('equipment_assignments', 1);
        if (in_array(getenv('INVENTORY_DELETE_BROWSER'), ['1', 'layout', 'workflow'], true)) {
            $branch = Location::factory()->create(['name' => 'Fictional branch', 'code' => 'REVIEW-BRANCH']);
            foreach (['BULK-PAPER', 'BULK-CABLE'] as $code) {
                $item = Item::factory()->create(['code' => $code, 'name' => 'Fictional '.$code, 'tracking_type' => 'stock']);
                $stock->receive($item, $location, '12.5', $actor);
                $stock->transfer($item, $location, $branch, '2', 'Fictional demonstration', null, $actor, (string) Str::uuid());
                $stock->count($item, $location, '10', '10.5', '3', 'Fictional count', $actor, (string) Str::uuid());
            }
            $counts = Item::whereIn('code', ['BULK-PAPER', 'BULK-CABLE'])->pluck('id')->mapWithKeys(fn ($id) => [$id => '10'])->all();
            $countScope = app(StocktakeManager::class)->preview($location, $counts, 'Fictional matching office stocktake');
            app(StocktakeManager::class)->confirm($actor, $operations->open($actor, $operations->seal($actor, $countScope)));
            Location::factory()->create(['name' => 'Fictional empty branch', 'code' => 'REVIEW-EMPTY']);
            $asset = Item::factory()->create(['tracking_type' => 'asset', 'code' => 'REVIEW-ASSET', 'name' => str_repeat('Fictional office equipment ', 5)]);
            Equipment::factory()->count(18)->create(['item_id' => $asset->id, 'location_id' => $location->id]);
            $unused = Item::factory()->create(['code' => 'REVIEW-UNUSED', 'name' => 'Fictional unused notebook']);
            $archived = Item::factory()->create(['code' => 'REVIEW-ARCHIVED', 'name' => 'Fictional archived item']);
            $archived->delete();
            EquipmentReplacement::factory()->create(['user_id' => $actor->id, 'faulty_equipment_id' => Equipment::factory()->create(['asset_tag' => 'REVIEW-LAPTOP'])->id]);
            if (getenv('INVENTORY_DELETE_BROWSER') === 'workflow') {
                $store = Location::factory()->create(['name' => 'Demo Store', 'code' => 'C-COM-STORE']);
                $category = ItemCategory::factory()->create(['code' => 'C-COM', 'name' => 'Fictional C-Com supplies']);
                foreach ([['C-COM-PAPER', 'A4 paper', 'ream', '100'], ['C-COM-TONER', 'Printer Toner', 'piece', '30'], ['C-COM-CABLE', 'Network Cable', 'metre', '50']] as [$code, $name, $unit, $quantity]) {
                    $record = Item::factory()->create(['code' => $code, 'name' => $name, 'tracking_type' => 'stock', 'unit_of_measure' => $unit, 'item_category_id' => $category->id]);
                    $stock->receive($record, $store, $quantity, $actor);
                }
                for ($index = 1; $index <= 205; $index++) {
                    $record = Item::factory()->create(['code' => 'LARGE-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT), 'name' => 'Fictional large storeroom position '.$index, 'tracking_type' => 'stock', 'item_category_id' => $category->id]);
                    StockBalance::factory()->create(['item_id' => $record->id, 'location_id' => $store->id, 'quantity' => '10']);
                }
            }
            if (is_file($done)) {
                unlink($done);
            }
            $browser = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3311', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/'.$database.'.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'mysql', 'SESSION_COOKIE' => 'inventory_delete_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false', 'APP_URL' => 'http://127.0.0.1:8010'], timeout: 1200);
            $browser->start();
            expect($browser->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
            fwrite(STDOUT, 'DELETE_BROWSER_READY DONE_FILE='.$done."\n");
            $deadline = microtime(true) + 1100;
            while (! is_file($done) && microtime(true) < $deadline) {
                usleep(100000);
            }
            expect(is_file($done))->toBeTrue();
            if (getenv('INVENTORY_DELETE_BROWSER') === 'workflow') {
                expect(Item::where('code', 'C-COM-PAPER')->sole()->stockBalances()->sole()->quantity)->toBe('102.0000');
                expect(Item::where('code', 'C-COM-CABLE')->sole()->stockBalances()->sole()->quantity)->toBe('50.0000');
                expect(Item::where('code', 'C-COM-TONER')->sole()->stockBalances()->sole()->quantity)->toBe('22.0000');
                expect(StockMovement::whereHas('item', fn ($q) => $q->where('code', 'C-COM-PAPER'))->where('type', 'adjustment')->count())->toBe(1);
                expect(Equipment::where('asset_tag', 'C-COM-LAPTOP')->sole()->status)->toBe('disposed');
            }
            if (getenv('INVENTORY_DELETE_BROWSER') === '1') {
                expect(Item::withTrashed()->where('code', 'REVIEW-UNUSED')->exists())->toBeFalse();
                expect(Item::withTrashed()->whereIn('code', ['BULK-PAPER', 'BULK-CABLE'])->exists())->toBeFalse();
                expect(Equipment::withTrashed()->where('asset_tag', 'REVIEW-LAPTOP')->exists())->toBeFalse();
                expect($spare->fresh()->currentAssignment)->not->toBeNull();
            }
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
        DB::purge('mysql');
        $observer->statement('DROP DATABASE `'.$database.'`');
        DB::purge('admin');
    }
})->group('mariadb');
