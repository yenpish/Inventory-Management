<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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
    $browser = null;
    $done = sys_get_temp_dir().DIRECTORY_SEPARATOR.$database.'.done';
    try {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['email' => 'browser-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'viewer-review@example.test', 'password' => 'password']);
        Item::factory()->create(['tracking_type' => 'asset', 'code' => 'DEMO-LAPTOP', 'name' => str_repeat('Fictional office laptop ', 4)]);
        Location::factory()->create(['code' => 'DEMO-HQ', 'name' => 'Fictional headquarters']);
        Location::factory()->create(['code' => 'DEMO-BRANCH', 'name' => 'Fictional branch']);
        if (getenv('INVENTORY_EQUIPMENT_BROWSER') === '1') {
            $browser = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3311', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => base_path('bootstrap/cache/'.$database.'.php'), 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'mysql', 'SESSION_COOKIE' => 'inventory_equipment_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false'], timeout: 1200);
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
        } else {
            $this->actingAs($actor)->post(route('equipment.store'), ['item_id' => Item::sole()->id, 'location_id' => Location::first()->id, 'asset_tag' => 'USE-01', 'brand' => 'Fictional', 'model' => 'Laptop', 'status' => 'available'])->assertSessionHasNoErrors();
            expect(Equipment::sole()->events()->sole()->action)->toBe('registered');
        }
    } finally {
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
