<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);
test('disposable MariaDB supports cleanup operational details and actual browser journeys', function () {
    if (getenv('INVENTORY_UX_MARIADB') !== '1') {
        $this->markTestSkipped('Opt in to the disposable UX database.');
    }
    $database = 'inventory_ux_verify_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    unset($source['url']);
    $source['timezone'] = '+00:00';
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['admin' => [...$source, 'database' => ''], 'mysql' => [...$source, 'database' => $database]], 'session.driver' => 'array', 'cache.default' => 'array']);
    $admin = DB::connection('admin');
    $created = false;
    $server = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.$database.'.done';
    try {
        if (! preg_match('/\Ainventory_ux_verify_[a-f0-9]{24}\z/', $database) || $admin->selectOne('SELECT DATABASE() AS name')->name !== null) {
            throw new RuntimeException('Unsafe UX provisioning.');
        }
        $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        expect(DB::selectOne('SELECT DATABASE() AS name')->name)->toBe($database);
        $this->artisan('migrate', ['--database' => 'mysql', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['name' => 'Fictional Reviewer', 'email' => 'browser-review@example.test']);
        User::factory()->create(['name' => 'Fictional Viewer', 'email' => 'viewer-review@example.test']);
        $category = ItemCategory::factory()->create(['code' => 'REVIEW-SUPPLIES', 'name' => 'Review supplies']);
        $assets = ItemCategory::factory()->create(['code' => 'REVIEW-ASSETS', 'name' => 'Review equipment']);
        $hq = Location::factory()->create(['code' => 'REVIEW-HQ', 'name' => 'Review Headquarters']);
        $branch = Location::factory()->create(['code' => 'REVIEW-BRANCH', 'name' => 'Review Branch']);
        $repair = Location::factory()->create(['code' => 'REVIEW-REPAIR', 'name' => 'Review Repair Room']);
        $paper = Item::factory()->create(['code' => 'REVIEW-PAPER', 'name' => 'Review A4 paper', 'item_category_id' => $category->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'ream']);
        $asset = Item::factory()->create(['code' => 'REVIEW-LAPTOP', 'name' => 'Review office laptop', 'item_category_id' => $assets->id, 'tracking_type' => 'asset', 'unit_of_measure' => 'piece']);
        app(StockManager::class)->receive($paper, $hq, '20', $actor);
        app(StockManager::class)->count($paper, $hq, '17', '20', '18', 'Review physical count', $actor, (string) Str::uuid());
        $spare = Equipment::factory()->create(['asset_tag' => 'REVIEW-SPARE', 'item_id' => $asset->id, 'location_id' => $hq->id]);
        $assigned = Equipment::factory()->create(['asset_tag' => 'REVIEW-ASSIGNED', 'item_id' => $asset->id, 'location_id' => $branch->id]);
        app(EquipmentAssignmentManager::class)->assign($assigned, 'Fictional Amina', 'Review operations', $actor, (string) Str::uuid());
        $broken = Equipment::factory()->create(['asset_tag' => 'REVIEW-REPAIR', 'item_id' => $asset->id, 'location_id' => $hq->id]);
        app(EquipmentLifecycleManager::class)->record($broken, 'repair', $repair, 'Keyboard fault', $actor, (string) Str::uuid());
        $this->actingAs($actor);
        $this->get(route('items.show', $paper))->assertOk()->assertSee('Replenish')->assertSee('Review Headquarters');
        $this->get(route('locations.show', $branch))->assertOk()->assertSee('Fictional Amina');
        $this->get(route('equipment.show', $assigned))->assertOk()->assertSee('Assigned')->assertSee('Return for repair');
        $this->get(route('records.show', ['items', $paper->id]))->assertOk()->assertSee('recorded stock positions')->assertDontSee('Permanently delete');
        if (in_array(getenv('INVENTORY_UX_BROWSER'), ['1', 'layout'], true)) {
            $server = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/'.$database.'.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'mysql', 'SESSION_COOKIE' => 'inventory_ux_review_session', 'CACHE_STORE' => 'database', 'DB_CACHE_CONNECTION' => 'mysql', 'APP_URL' => 'http://127.0.0.1:8010'], timeout: 720);
            $server->start();
            expect($server->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
            fwrite(STDOUT, 'BROWSER_READY http://127.0.0.1:8010 DONE_FILE='.$done."\n");
            $deadline = microtime(true) + 600;
            while (! is_file($done) && microtime(true) < $deadline && $server->isRunning()) {
                usleep(100000);
            }
            if (! is_file($done)) {
                throw new RuntimeException('Browser review was not completed before the deadline.');
            }
        }
        if (getenv('INVENTORY_UX_BROWSER') === '1') {
            $reviewItem = Item::where('code', 'BROWSER-PAPER')->sole();
            expect($reviewItem->stockBalances()->where('location_id', $hq->id)->sole()->quantity)->toBe('6.0000');
            expect($reviewItem->stockBalances()->where('location_id', $branch->id)->sole()->quantity)->toBe('2.2500');
            expect(StockCount::where('item_id', $reviewItem->id)->count())->toBe(1);
            expect(StockTransfer::where('item_id', $reviewItem->id)->count())->toBe(1);
            expect(Equipment::where('asset_tag', 'BROWSER-LT-001')->sole()->status)->toBe('disposed');
            expect(ItemCategory::where('code', 'BROWSER-DELETE')->exists())->toBeFalse();
        }
    } finally {
        if ($server !== null && $server->isRunning()) {
            $server->stop();
        }
        if (is_file($done)) {
            unlink($done);
        }
        DB::purge('mysql');
        if ($created && preg_match('/\Ainventory_ux_verify_[a-f0-9]{24}\z/', $database)) {
            $admin->statement('DROP DATABASE `'.$database.'`');
        }
        DB::purge('admin');
    }
})->group('mariadb');
