<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RailwayDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->previousEmail = getenv('INVENTORY_DEMO_ADMIN_EMAIL');
    putenv('INVENTORY_DEMO_ADMIN_EMAIL=fictional-admin@example.test');
});

afterEach(function () {
    putenv($this->previousEmail === false ? 'INVENTORY_DEMO_ADMIN_EMAIL' : 'INVENTORY_DEMO_ADMIN_EMAIL='.$this->previousEmail);
});

function isolatedRailwaySeeder(): RailwayDemoSeeder
{
    return new class extends RailwayDemoSeeder
    {
        protected function assertRailwayTarget(): void {}
    };
}

test('Railway seeding refuses the ordinary test environment', function () {
    expect(fn () => app(RailwayDemoSeeder::class)->run())->toThrow(RuntimeException::class, 'deployed production Railway');
    $this->assertDatabaseCount('items', 0);
});

test('Railway sample preserves existing data and has consistent stock equipment and history', function () {
    $admin = User::factory()->administrator()->create(['email' => 'fictional-admin@example.test']);
    $existing = Item::factory()->create(['code' => 'EXISTING-PAPER']);
    $beforeUser = $admin->fresh()->getAttributes();
    $beforeItem = $existing->fresh()->getAttributes();
    isolatedRailwaySeeder()->run();
    expect($admin->fresh()->getAttributes())->toBe($beforeUser);
    expect($existing->fresh()->getAttributes())->toBe($beforeItem);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('equipment_replacements', 1);
    $this->assertDatabaseCount('stocktakes', 1);
    $this->assertDatabaseCount('stocktake_entries', 2);
    expect(StockMovement::where('reason', 'like', 'Multiple-item issue %')->count())->toBe(2);
    foreach (['DEMO-PAPER' => ['DEMO-STORE' => '9.0000', 'DEMO-BRANCH' => '4.0000'], 'DEMO-TONER' => ['DEMO-STORE' => '3.0000'], 'DEMO-CABLE' => ['DEMO-STORE' => '38.2500', 'DEMO-BRANCH' => '12.2500']] as $code => $positions) {
        foreach ($positions as $location => $quantity) {
            $balance = StockBalance::whereHas('item', fn ($query) => $query->where('code', $code))->whereHas('location', fn ($query) => $query->where('code', $location))->sole();
            expect($balance->quantity)->toBe($quantity);
            $previous = '0.0000';
            foreach (StockMovement::where('item_id', $balance->item_id)->where('location_id', $balance->location_id)->orderBy('id')->get() as $movement) {
                expect($movement->quantity_before)->toBe($previous);
                expect((int) str_replace('.', '', $movement->quantity_before) + (int) str_replace('.', '', $movement->quantity_change))->toBe((int) str_replace('.', '', $movement->quantity_after));
                $previous = $movement->quantity_after;
            }
            expect($previous)->toBe($quantity);
        }
    }
    foreach (['DEMO-LT-001' => 'available', 'DEMO-LT-002' => 'available', 'DEMO-LT-003' => 'assigned', 'DEMO-LT-004' => 'maintenance'] as $tag => $status) {
        $unit = Equipment::where('asset_tag', $tag)->sole();
        expect($unit->status)->toBe($status);
        expect($unit->currentAssignment()->count())->toBe($status === 'assigned' ? 1 : 0);
    }
    $count = StockMovement::count();
    expect(fn () => isolatedRailwaySeeder()->run())->toThrow(RuntimeException::class, 'Demo codes already exist');
    expect(StockMovement::count())->toBe($count);
});

test('Railway sample requires an existing administrator without provisioning accounts', function (bool $viewerExists) {
    if ($viewerExists) {
        User::factory()->create(['email' => 'fictional-admin@example.test']);
    }
    expect(fn () => isolatedRailwaySeeder()->run())->toThrow(RuntimeException::class, 'existing administrator');
    $this->assertDatabaseCount('users', $viewerExists ? 1 : 0);
    $this->assertDatabaseCount('items', 0);
})->with([false, true]);

test('archived demo codes block insertion and remain untouched', function () {
    User::factory()->administrator()->create(['email' => 'fictional-admin@example.test']);
    $item = Item::factory()->create(['code' => 'DEMO-EXISTING']);
    $item->delete();
    expect(fn () => isolatedRailwaySeeder()->run())->toThrow(RuntimeException::class, 'Demo codes already exist');
    expect($item->fresh()->trashed())->toBeTrue();
    $this->assertDatabaseCount('items', 1);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('failed sample preparation rolls back all newly created records', function () {
    User::factory()->administrator()->create(['email' => 'fictional-admin@example.test']);
    $seeder = new class extends RailwayDemoSeeder
    {
        protected function assertRailwayTarget(): void {}

        protected function seedInventory(User $actor, bool $includeCleanupExamples = true): void
        {
            parent::seedInventory($actor, $includeCleanupExamples);
            throw new RuntimeException('Fictional failure');
        }
    };
    expect(fn () => $seeder->run())->toThrow(RuntimeException::class, 'Fictional failure');
    $this->assertDatabaseCount('items', 0);
    $this->assertDatabaseCount('equipment', 0);
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
    $this->assertDatabaseCount('users', 1);
});
