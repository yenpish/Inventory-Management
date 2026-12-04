<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\Stocktake;
use App\Models\User;
use App\StockManager;

beforeEach(function () {
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

function navigationDocument(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML($html);

    return new DOMXPath($document);
}

test('minimum forms labels and location reports keep their owning sidebar section active', function () {
    $unit = Equipment::factory()->create();
    foreach ([route('minimums.edit') => 'balances.index', route('labels.show', $unit) => 'equipment.index', route('locations.snapshot', $unit->location) => 'locations.index'] as $url => $section) {
        $page = $this->get($url)->assertOk();
        $xpath = navigationDocument($page->getContent());
        expect($xpath->query('//a[@href="'.route($section).'" and @aria-current="page"]')->length)->toBe(2);
    }
});

test('deleted items has one administrator sidebar home outside the account menu', function () {
    $page = $this->get(route('deleted-records.index'))->assertOk();
    $xpath = navigationDocument($page->getContent());
    expect($xpath->query('//a[@href="'.route('deleted-records.index').'" and @aria-current="page"]')->length)->toBe(2);
    expect($xpath->query('//header//a[@href="'.route('deleted-records.index').'"]')->length)->toBe(0);
    expect($xpath->query('//a[@aria-label="Deleted Items"]//svg')->length)->toBe(2);
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertDontSee('aria-label="Deleted Items"', false);
    $this->get(route('deleted-records.index'))->assertForbidden();
});

test('count history has a single parent link and no competing starting actions', function () {
    $page = $this->get(route('counts.index'))->assertOk()->assertSee('Count history')->assertDontSee('Physical count history')->assertDontSee('Individual count history');
    $xpath = navigationDocument($page->getContent());
    expect($xpath->query('//main/a[@href="'.route('stocktakes.index').'"]')->length)->toBe(1);
    expect($xpath->query('//main//a[@href="'.route('counts.create').'"]')->length)->toBe(0);
    expect($xpath->query('//main//a[@href="'.route('stocktakes.create').'"]')->length)->toBe(0);
    $this->get(route('stocktakes.index'))->assertSee('Count stock')->assertSee('Count history');
});

test('contextual counting uses the common worksheet and excludes unavailable items', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    $archived = Item::factory()->create(['tracking_type' => 'stock']);
    foreach ([$item, $other, $archived] as $record) {
        app(StockManager::class)->receive($record, $location, '5');
    }
    $archived->delete();
    $page = $this->get(route('stocktakes.create', ['item' => $item->id, 'location' => $location->id]))->assertOk()->assertSee($item->code)->assertDontSee($other->code)->assertDontSee($archived->code);
    $page->assertSee('Count an unlisted item')->assertSee('Set minimum')->assertSee(route('minimums.edit', ['location' => $location->id, 'item' => $item->id]));
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk()->assertSee($other->code)->assertDontSee($archived->code);
    $this->get(route('stocktakes.create', ['item' => $archived->id]))->assertNotFound();
    $asset = Item::factory()->create(['tracking_type' => 'asset']);
    $this->get(route('stocktakes.create', ['item' => $asset->id]))->assertNotFound();
    $this->get(route('items.show', $item))->assertSee('href="'.route('stocktakes.create', ['item' => $item->id]).'"', false);
});

test('one item counting follows worksheet review report and count history without changing other stock', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $location, '10.5');
    app(StockManager::class)->receive($other, $location, '4');
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk();
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts' => [$item->id => '8.25', $other->id => ''], 'reason' => 'Fictional office check'])->assertOk()->assertSee('Confirm count')->assertSee('-2.25');
    $this->get(route('stocktakes.index'))->assertOk();
    expect($item->stockBalances()->sole()->quantity)->toBe('10.5000');
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertRedirect(route('stocktakes.show', Stocktake::sole()));
    $this->get(route('stocktakes.show', Stocktake::sole()))->assertOk()->assertSee('Print report')->assertSee('8.25');
    $this->get(route('counts.index'))->assertOk()->assertSee('Fictional office check')->assertSee('href="'.route('items.show', $item).'"', false);
    expect($other->stockBalances()->sole()->quantity)->toBe('4.0000');
    $this->assertDatabaseCount('stocktake_entries', 1);
    $this->assertDatabaseCount('stock_counts', 1);
    $this->assertDatabaseCount('stock_movements', 3);
});

test('record details and edit cancellation return to deterministic parent pages', function () {
    $item = Item::factory()->create();
    $location = Location::factory()->create();
    $unit = Equipment::factory()->create();
    foreach ([['items.show', $item, 'items.index'], ['locations.show', $location, 'locations.index'], ['equipment.show', $unit, 'equipment.index']] as [$route, $record, $parent]) {
        $page = $this->get(route($route, $record))->assertOk();
        $xpath = navigationDocument($page->getContent());
        expect($xpath->query('//main/a[contains(@class,"page-back") and @href="'.route($parent).'"]')->length)->toBe(1);
    }
    $this->get(route('catalog.edit', ['items', $item->id]))->assertSee('href="'.route('items.show', $item).'"', false);
    $this->actingAs(User::factory()->create())->get(route('counts.index'))->assertOk()->assertDontSee('Confirm count');
    $this->get(route('stocktakes.create'))->assertForbidden();
});
