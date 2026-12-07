<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('disposable SQLite fixture verifies browser CSV review confirmation and retry', function () {
    if (getenv('INVENTORY_BULK_RECEIPT_BROWSER') !== '1') {
        $this->markTestSkipped('Opt in for the disposable CSV browser fixture.');
    }
    $prefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory-bulk-'.bin2hex(random_bytes(12));
    $database = $prefix.'.sqlite';
    touch($database);
    DB::purge();
    config(['database.default' => 'sqlite', 'database.connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]]);
    expect(DB::connection()->getDriverName())->toBe('sqlite')->and(DB::connection()->getDatabaseName())->toBe($database);
    $server = null;
    try {
        $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['email' => 'bulk-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'bulk-viewer@example.test', 'password' => 'password']);
        $office = Location::factory()->create(['code' => 'DEMO-OFFICE', 'name' => 'Fictional office']);
        $store = Location::factory()->create(['code' => 'DEMO-STORE', 'name' => 'Fictional store']);
        $paper = Item::factory()->create(['code' => 'DEMO-PAPER', 'name' => 'Fictional A4 paper', 'tracking_type' => 'stock', 'unit_of_measure' => 'ream']);
        Item::factory()->create(['code' => 'DEMO-TONER', 'name' => 'Fictional printer toner', 'tracking_type' => 'stock', 'unit_of_measure' => 'cartridge']);
        Item::factory()->create(['code' => 'DEMO-PENS', 'name' => 'Fictional pens', 'tracking_type' => 'stock', 'unit_of_measure' => 'box']);
        app(StockManager::class)->receive($paper, $office, '7', $actor);
        $csv = file_get_contents(resource_path('samples/stock-receipts.csv'));
        file_put_contents($prefix.'-invalid.csv', str_replace('DEMO-PENS,DEMO-OFFICE,12,', 'DEMO-PENS,DEMO-OFFICE,0,', $csv));
        $server = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'APP_URL' => 'http://127.0.0.1:8010', 'APP_CONFIG_CACHE' => $prefix.'.config.php', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'sqlite', 'SESSION_COOKIE' => 'inventory_bulk_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false'], timeout: 1200);
        $server->start();
        expect($server->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
        fwrite(STDOUT, 'BULK_BROWSER_READY PREFIX='.$prefix."\n");
        $deadline = microtime(true) + 1100;
        while (! is_file($prefix.'.reviewed') && microtime(true) < $deadline) {
            usleep(100000);
        }
        expect(is_file($prefix.'.reviewed'))->toBeTrue();
        expect(StockMovement::count())->toBe(1)->and($paper->stockBalances()->sole()->quantity)->toBe('7.0000')->and(DB::table('record_operations')->count())->toBe(0);
        fwrite(STDOUT, "BULK_PREVIEW_UNCHANGED\n");
        while (! is_file($prefix.'.done') && microtime(true) < $deadline) {
            usleep(100000);
        }
        expect(is_file($prefix.'.done'))->toBeTrue();
        expect(StockMovement::count())->toBe(6)->and(DB::table('record_operations')->count())->toBe(1);
        expect($paper->stockBalances()->where('location_id', $office->id)->sole()->quantity)->toBe('17.0000');
        expect($paper->stockBalances()->where('location_id', $store->id)->sole()->quantity)->toBe('5.5000');
    } finally {
        if ($server !== null && $server->isRunning()) {
            $server->stop();
        }
        DB::purge('sqlite');
        foreach (['.sqlite', '.sqlite-journal', '.sqlite-wal', '.sqlite-shm', '.reviewed', '.done', '-invalid.csv'] as $suffix) {
            if (is_file($prefix.$suffix)) {
                unlink($prefix.$suffix);
            }
        }
    }
});
