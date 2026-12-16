<?php

use App\AssetLabelQr;
use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    config(['app.url' => 'http://inventory-management.test']);
});

test('asset QR contains a stable configured protected URL without recipient or serial details', function () {
    $unit = Equipment::factory()->create(['serial_number' => null]);
    $qr = app(AssetLabelQr::class);
    $url = 'http://inventory-management.test/equipment/'.$unit->id;
    expect($qr->url($unit))->toBe($url);
    $image = $qr->image($unit);
    $xml = new DOMDocument;
    expect($xml->loadXML(base64_decode(substr($image, strpos($image, ',') + 1))))->toBeTrue();
    expect($xml->documentElement->localName)->toBe('svg');
    $this->get('/equipment/'.$unit->id)->assertRedirectToRoute('login')->assertSessionHas('url.intended', route('equipment.show', $unit));
    $viewer = User::factory()->create();
    $this->actingAs($viewer)->get('http://other-inventory.test/equipment/'.$unit->id.'/label')->assertOk()->assertSee('Label links use')->assertSee($image, false)->assertSee('href="'.$url.'"', false)->assertDontSee('Serial:');
    $admin = User::factory()->administrator()->create();
    app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional Amina', null, $admin);
    expect($qr->image($unit->fresh()))->toBe($image);
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Fictional Amina')->assertDontSee('Return for repair');
    if (getenv('INVENTORY_QR_VERIFY_PATH')) {
        file_put_contents(getenv('INVENTORY_QR_VERIFY_PATH'), base64_decode(substr($image, strpos($image, ',') + 1)));
        file_put_contents(getenv('INVENTORY_QR_VERIFY_PATH').'.url', $url);
    }
});

test('existing archived deleted and retired equipment lookups remain protected and truthful', function () {
    $unit = Equipment::factory()->create(['status' => 'retired']);
    $qr = app(AssetLabelQr::class);
    $original = $qr->url($unit);
    $unit->delete();
    $this->actingAs(User::factory()->create())->get(route('equipment.show', $unit))->assertOk()->assertSee('Archived record.')->assertSee('Retired');
    DB::table('equipment')->where('id', $unit->id)->update(['removed_at' => now()]);
    expect($qr->url($unit->fresh()))->toBe($original);
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Deleted record.');
    $this->get('/equipment/999999')->assertNotFound();
});

test('location snapshot includes all current physical records without pagination or custody-based omissions', function () {
    $this->freezeTime();
    $location = Location::factory()->create(['name' => 'Fictional branch']);
    $outside = Location::factory()->create();
    $stock = Item::factory()->create(['tracking_type' => 'stock', 'name' => 'Fictional paper']);
    StockBalance::factory()->create(['item_id' => $stock->id, 'location_id' => $location->id, 'quantity' => '4.2500', 'minimum_quantity' => '10.0000']);
    $units = Equipment::factory()->count(21)->create(['location_id' => $location->id]);
    $units[1]->delete();
    $units[2]->delete();
    DB::table('equipment')->where('id', $units[2]->id)->update(['removed_at' => now()]);
    Equipment::factory()->create(['asset_tag' => 'FIC-MAINTENANCE', 'location_id' => $location->id, 'status' => 'maintenance']);
    Equipment::factory()->create(['asset_tag' => 'OUTSIDE-UNIT', 'location_id' => $outside->id]);
    $admin = User::factory()->administrator()->create();
    app(EquipmentAssignmentManager::class)->assign($units[0], 'Fictional Amina', null, $admin);
    $this->get(route('locations.snapshot', $location))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $page = $this->get(route('locations.snapshot', $location))->assertOk()->assertSee('4.25')->assertSee('5.75')->assertSee('Fictional Amina')->assertSee('Assigned')->assertSee('Maintenance')->assertSee('Print inventory')->assertDontSee('OUTSIDE-UNIT')->assertDontSee($units[1]->asset_tag)->assertDontSee($units[2]->asset_tag);
    expect($page->viewData('equipment'))->toHaveCount(20);
    expect($page->viewData('generatedAt')->equalTo(now()))->toBeTrue();
    $this->get(route('locations.snapshot', $outside))->assertOk()->assertSee('No stock at this location.');
    $empty = Location::factory()->create();
    $this->get(route('locations.snapshot', $empty))->assertOk()->assertSee('No stock at this location.')->assertSee('No equipment at this location.');
    expect($units[0]->fresh()->status)->toBe('assigned');
});

test('restock watchlist follows exact physical counts and receipts at the correct location', function () {
    $admin = User::factory()->administrator()->create();
    $this->actingAs($admin);
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'FIC-PAPER']);
    $location = Location::factory()->create();
    $stock = app(StockManager::class);
    $stock->receive($item, $location, '12', $admin);
    $stock->count($item, $location, '4.2501', '12', '10', 'Fictional physical count', $admin, (string) Str::uuid());
    $page = $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertSee('FIC-PAPER')->assertSee('5.7499')->assertSee('Receive stock')->assertDontSee('@elseif')->assertDontSee('@endcan');
    expect($page->viewData('balances')->sole()->shortage())->toBe('5.7499');
    $this->get(route('dashboard'))->assertOk()->assertSee('need 5.7499')->assertSee('View restock watchlist');
    $stock->receive($item, $location, '5.7499', $admin);
    $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertDontSee('FIC-PAPER');
    expect($item->stockBalances()->sole()->quantity)->toBe('10.0000');
    $this->assertDatabaseCount('stock_counts', 1);
    $this->assertDatabaseCount('stock_movements', 3);
    $item->update(['is_active' => false]);
    $this->get(route('balances.index', ['balance' => 'low']))->assertDontSee('FIC-PAPER');
});

test('shortage formatting preserves all four decimals and the DECIMAL boundary without floats', function (string $quantity, ?string $minimum, string $expected) {
    $balance = new StockBalance(['quantity' => $quantity]);
    $balance->minimum_quantity = $minimum;
    expect($balance->shortage())->toBe($expected);
})->with([['0.0000', '99999999999999.9999', '99999999999999.9999'], ['99999999999999.9998', '99999999999999.9999', '0.0001'], ['8.2500', '10.0000', '1.75'], ['12.0000', '10.0000', '0'], ['0.0000', null, '0']]);

test('low-stock results exclude inactive archived and removed item or location records', function () {
    $this->actingAs(User::factory()->create());
    foreach (['inactive-item', 'archived-item', 'deleted-item', 'inactive-location', 'archived-location', 'deleted-location'] as $state) {
        $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => $state]);
        $location = Location::factory()->create();
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '1', 'minimum_quantity' => '5']);
        $target = str_ends_with($state, 'item') ? $item : $location;
        if (str_starts_with($state, 'inactive')) {
            $target->update(['is_active' => false]);
        } else {
            $target->delete();
        }
        if (str_starts_with($state, 'deleted')) {
            $target->removed_at = now();
            $target->save();
        }
        $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertDontSee($item->code)->assertDontSee('Receive stock');
    }
});
