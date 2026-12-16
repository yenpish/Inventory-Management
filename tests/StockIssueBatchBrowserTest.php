<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Models\StocktakeEntry;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('disposable browser fixture verifies multiple issue review cancellation and confirmation', function () {
    if (getenv('INVENTORY_ISSUE_BROWSER') !== '1') {
        $this->markTestSkipped('Opt in for the disposable multiple issue browser fixture.');
    }
    $prefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventory-issue-'.bin2hex(random_bytes(12));
    $database = $prefix.'.sqlite';
    touch($database);
    DB::purge();
    config(['database.default' => 'sqlite', 'database.connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]]);
    expect(DB::connection()->getDriverName())->toBe('sqlite')->and(DB::connection()->getDatabaseName())->toBe($database);
    $server = null;
    try {
        $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['name' => 'Fictional reviewer', 'email' => 'issue-review@example.test', 'password' => 'password']);
        User::factory()->create(['email' => 'issue-viewer@example.test', 'password' => 'password']);
        $office = Location::factory()->create(['code' => 'DEMO-OFFICE', 'name' => 'Fictional office with a longer branch name']);
        $store = Location::factory()->create(['code' => 'DEMO-EMPTY', 'name' => 'Fictional empty store']);
        Location::factory()->count(12)->create(['parent_id' => $office->id]);
        $paper = Item::factory()->create(['code' => 'DEMO-PAPER', 'name' => 'Fictional A4 paper for the branch stationery cupboard', 'tracking_type' => 'stock', 'unit_of_measure' => 'ream']);
        $toner = Item::factory()->create(['code' => 'DEMO-TONER', 'name' => 'Fictional printer toner', 'tracking_type' => 'stock', 'unit_of_measure' => 'cartridge']);
        app(StockManager::class)->receive($paper, $office, '10.5', $actor);
        app(StockManager::class)->receive($toner, $office, '4.1234', $actor);
        for ($index = 1; $index <= 120; $index++) {
            $item = Item::factory()->create(['code' => sprintf('DEMO-SUPPLY-%03d', $index), 'name' => sprintf('Fictional catalogue supply %03d with a longer descriptive name', $index), 'tracking_type' => 'stock', 'unit_of_measure' => 'metre']);
            StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $office->id, 'quantity' => '125.1234', 'minimum_quantity' => $index === 1 ? '150' : null]);
        }
        $count = app(StockManager::class)->count($paper, $office, '10.5', '10.5', null, 'Fictional unchanged physical count', $actor, (string) Str::uuid());
        $session = Stocktake::factory()->create(['location_id' => $office->id, 'user_id' => $actor->id]);
        StocktakeEntry::factory()->create(['stocktake_id' => $session->id, 'stock_count_id' => $count->id, 'item_id' => $paper->id]);
        $asset = Item::factory()->create(['code' => 'DEMO-LAPTOP', 'name' => 'Fictional business laptop with a long equipment description', 'tracking_type' => 'asset']);
        $faulty = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $office->id, 'asset_tag' => 'DEMO-LAPTOP-01']);
        $spare = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $store->id, 'asset_tag' => 'DEMO-LAPTOP-02']);
        app(EquipmentAssignmentManager::class)->assign($faulty, 'Fictional recipient with a longer name', 'Demo operations', $actor, (string) Str::uuid());
        $server = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host=127.0.0.1', '--port=8010', '--no-reload', '--no-interaction'], base_path(), ['APP_ENV' => 'local', 'APP_URL' => 'http://127.0.0.1:8010', 'APP_CONFIG_CACHE' => $prefix.'.config.php', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'sqlite', 'SESSION_COOKIE' => 'inventory_issue_review', 'CACHE_STORE' => 'array', 'INVENTORY_LOCAL_MAINTENANCE' => 'false'], timeout: 1800);
        $server->start();
        expect($server->waitUntil(fn (string $type, string $chunk): bool => str_contains($chunk, '8010')))->toBeTrue();
        fwrite(STDOUT, 'ISSUE_BROWSER_READY PREFIX='.$prefix."\n");
        $deadline = microtime(true) + 1700;
        while (! is_file($prefix.'.reviewed') && microtime(true) < $deadline) {
            usleep(100000);
        }
        expect(is_file($prefix.'.reviewed'))->toBeTrue();
        expect(StockMovement::count())->toBe(2)->and($paper->stockBalances()->sole()->quantity)->toBe('10.5000')->and($toner->stockBalances()->sole()->quantity)->toBe('4.1234')->and(DB::table('record_operations')->count())->toBe(0);
        fwrite(STDOUT, "ISSUE_PREVIEW_UNCHANGED\n");
        while (! is_file($prefix.'.done') && microtime(true) < $deadline) {
            usleep(100000);
        }
        expect(is_file($prefix.'.done'))->toBeTrue();
        expect(StockMovement::count())->toBe(4)->and(DB::table('record_operations')->count())->toBe(2);
        expect($paper->stockBalances()->sole()->quantity)->toBe('8.2500')->and($toner->stockBalances()->sole()->quantity)->toBe('4.0000');
        expect(EquipmentReplacement::count())->toBe(1);
        expect($faulty->fresh()->status)->toBe('maintenance')->and($faulty->fresh()->currentAssignment)->toBeNull();
        expect($spare->fresh()->status)->toBe('assigned')->and($spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient with a longer name');
        expect(DB::table('equipment_assignments')->count())->toBe(2);
        expect(DB::table('stock_counts')->count())->toBe(1);
    } finally {
        if ($server !== null && $server->isRunning()) {
            $server->stop();
        }
        DB::purge('sqlite');
        foreach (['.sqlite', '.sqlite-journal', '.sqlite-wal', '.sqlite-shm', '.reviewed', '.done'] as $suffix) {
            if (is_file($prefix.$suffix)) {
                unlink($prefix.$suffix);
            }
        }
    }
});
