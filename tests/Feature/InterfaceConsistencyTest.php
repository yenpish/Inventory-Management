<?php

use App\Models\Equipment;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});

test('dashboard avoids empty panels and keeps history and operational destinations accessible', function () {
    $page = $this->get(route('dashboard'))->assertOk()->assertSee('No minimum levels configured')->assertSee('No recent activity.')->assertDontSee('No stock below minimum.');
    foreach (['stocktakes.index', 'replacements.index', 'movements.index'] as $route) {
        $page->assertSee(route($route), false);
    }
    $page->assertDontSee('No completed replacements.')->assertDontSee('No completed stocktakes.')->assertDontSee('No eligible spare equipment.');
});

test('restock states distinguish unknown minimums from healthy configured stock and filtered shortages', function () {
    $url = route('balances.index', ['balance' => 'low']);
    $this->get($url)->assertOk()->assertSee('No minimum levels configured')->assertSee('Filters applied')->assertSee('Restock watchlist');
    $balance = StockBalance::factory()->create(['quantity' => '10', 'minimum_quantity' => '5']);
    $this->get($url)->assertOk()->assertSee('No stock below minimum')->assertDontSee('No minimum levels configured');
    $this->get(route('dashboard'))->assertOk()->assertSee('No stock below minimum.');
    $balance->quantity = '1.2500';
    $balance->save();
    $this->get($url)->assertOk()->assertSee('3.75')->assertSee($balance->item->name);
    $this->get(route('balances.index', ['balance' => 'low', 'q' => 'NoMatchingFictionalItem']))->assertOk()->assertSee('No matching stock below minimum');
    $this->get(route('dashboard'))->assertOk()->assertSee($balance->item->name)->assertSee('Restock watchlist');
});

test('unknown minimum in the printable snapshot stays distinct from zero shortage', function () {
    $location = Location::factory()->create();
    StockBalance::factory()->create(['location_id' => $location->id, 'quantity' => '2', 'minimum_quantity' => null]);
    $this->get(route('locations.snapshot', $location))->assertOk()->assertSee('Not set')->assertSee('—')->assertDontSee('Below minimum');
});

test('equipment and location detail actions use one coherent header group and retain permissions', function () {
    $unit = Equipment::factory()->create();
    $page = $this->get(route('equipment.show', $unit))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@href="'.route('labels.show', $unit).'" and contains(@class,"button-secondary")]')->length)->toBe(1);
    $this->get(route('locations.show', $unit->location))->assertOk()->assertSee('Location actions')->assertSee('Print inventory');
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Print asset label')->assertDontSee('Edit details')->assertDontSee('Archive '.$unit->asset_tag);
    $this->get(route('locations.show', $unit->location))->assertOk()->assertSee('Print inventory')->assertDontSee('Edit location');
});

test('dashboard keeps real maintenance and spare records visible', function () {
    $maintenance = Equipment::factory()->create(['status' => 'maintenance']);
    $spare = Equipment::factory()->create();
    $this->get(route('dashboard'))->assertOk()->assertSee($maintenance->asset_tag)->assertSee($spare->asset_tag)->assertDontSee('@endif')->assertDontSee('@endcan');
});
