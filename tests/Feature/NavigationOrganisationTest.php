<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\StockManager;

beforeEach(function () {
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});

test('primary stock pages do not repeat sidebar navigation and counts belong to stocktakes', function () {
    foreach (['balances.index', 'movements.index', 'counts.index', 'stocktakes.index'] as $route) {
        $page = $this->get(route($route))->assertOk()->assertDontSee('Stock sections')->assertDontSee('Recorded quantities. A physical count confirms what remains.');
        $document = new DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new DOMXPath($document);
        expect($xpath->query('//main/nav')->length)->toBe(0);
    }
    $this->get(route('stocktakes.index'))->assertSee('Individual count history')->assertSee('Start stocktake');
    $page = $this->get(route('counts.index'))->assertSee('Physical count history');
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//nav[@aria-label="Main navigation"]/a[@aria-current="page" and @href="'.route('stocktakes.index').'"]')->length)->toBe(2);
});

test('empty location shows one compact section and no irrelevant status filter', function () {
    $place = Location::factory()->create();
    $stock = $this->get(route('locations.show', $place))->assertOk()->assertSee('No stock at this location.')->assertSee('Receive stock')->assertDontSee('Equipment status')->assertDontSee('No equipment registered');
    expect(substr_count($stock->getContent(), 'aria-label="Location content"'))->toBe(1);
    $this->get(route('locations.show', [$place, 'section' => 'equipment']))->assertOk()->assertDontSee('No stock at this location.')->assertDontSee('name="equipment_status"', false)->assertSee('No equipment here');
});

test('populated location sections paginate and keep their filters scoped to equipment', function () {
    $place = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $place, '2.125');
    Equipment::factory()->count(17)->create(['location_id' => $place->id]);
    $this->get(route('locations.show', $place))->assertOk()->assertSee('2.125')->assertDontSee('name="equipment_status"', false);
    $this->get(route('locations.show', [$place, 'section' => 'equipment']))->assertOk()->assertSee('name="equipment_status"', false)->assertSee('Next')->assertDontSee('Recorded quantity');
});

test('empty item has one useful empty state and asset items show their equipment', function () {
    $stock = Item::factory()->create(['tracking_type' => 'stock']);
    $this->get(route('items.show', $stock))->assertOk()->assertSee('Receive stock')->assertDontSee('No stock operations recorded')->assertDontSee('Recent movements');
    $asset = Item::factory()->create(['tracking_type' => 'asset']);
    $unit = Equipment::factory()->create(['item_id' => $asset->id]);
    $this->get(route('items.show', $asset))->assertOk()->assertSee($unit->asset_tag)->assertSee('Register equipment')->assertDontSee('No recorded stock positions');
});
