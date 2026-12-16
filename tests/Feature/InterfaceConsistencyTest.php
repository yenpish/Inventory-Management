<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StocktakeEntry;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});

test('dashboard avoids empty panels and keeps history and operational destinations accessible', function () {
    $page = $this->get(route('dashboard'))->assertOk()->assertSee('No minimum levels configured')->assertSee('Not configured')->assertSee('Stock positions below minimum')->assertSee('Configure minimums')->assertSee(route('minimums.edit'), false)->assertSee(route('balances.index'), false)->assertDontSee(route('counts.create'), false)->assertSee('No recent activity.')->assertDontSee('No stock below minimum.');
    foreach (['stocktakes.index', 'replacements.index', 'movements.index'] as $route) {
        $page->assertSee(route($route), false);
    }
    $page->assertDontSee('No completed replacements.')->assertDontSee('No completed stocktakes.')->assertDontSee('No eligible spare equipment.');
});

test('dashboard minimum metric counts positions and matches the existing watchlist', function () {
    $first = StockBalance::factory()->create(['quantity' => '10', 'minimum_quantity' => '5']);
    $this->get(route('dashboard'))->assertOk()->assertViewHas('minimumPositionCount', 1)->assertViewHas('queues', fn ($queues) => $queues['low'] === 0)->assertDontSee('Not configured');
    $first->quantity = '1.2500';
    $first->save();
    StockBalance::factory()->create(['item_id' => $first->item_id, 'quantity' => '0', 'minimum_quantity' => '3']);
    $inactive = StockBalance::factory()->create(['quantity' => '0', 'minimum_quantity' => '9']);
    $inactive->item->update(['is_active' => false]);
    $this->get(route('dashboard'))->assertOk()->assertViewHas('minimumPositionCount', 2)->assertViewHas('queues', fn ($queues) => $queues['low'] === 2)->assertSee('3.75');
    $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->total() === 2);
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertDontSee('Configure minimums');
});

test('item metadata is labelled and descriptions remain optional and escaped', function (?string $description) {
    $item = Item::factory()->create(['description' => $description]);
    $page = $this->get(route('items.show', $item))->assertOk();
    foreach (['Item code', 'Category', 'Unit of measure', 'Tracking type', 'Status', $item->code, $item->category->name, $item->unit_of_measure] as $text) {
        $page->assertSee($text);
    }
    if ($description !== null) {
        $page->assertSee('Description')->assertSee($description);
    } else {
        $page->assertDontSee('Description');
    }
    $page->assertDontSee('@endif')->assertDontSee('@endcan')->assertDontSee('<script>fictional()</script>', false);
})->with([null, 'Fictional office supplies', str_repeat('Fictional long description ', 20).'<script>fictional()</script>']);

test('location headers distinguish parents and children and retain contextual stock shortcuts', function () {
    $parent = Location::factory()->create();
    $child = Location::factory()->create(['parent_id' => $parent->id]);
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $child, '2.1234', auth()->user());
    $this->get(route('locations.show', $parent))->assertOk()->assertSee('Sub-locations (1)')->assertSee($child->name)->assertViewHas('stockTotal', 0);
    $location = $this->get(route('locations.show', $child))->assertOk()->assertSee('Location code')->assertSee('Parent location')->assertSee($parent->name)->assertViewHas('stockTotal', 1);
    $itemPage = $this->get(route('items.show', $item))->assertOk();
    foreach (['receive', 'issue'] as $operation) {
        $location->assertSee(route('stock.create', ['operation' => $operation, 'location' => $child->id]), false);
        $itemPage->assertSee(route('stock.create', ['operation' => $operation, 'item' => $item->id]), false);
        $html = $this->get(route('stock.create', ['operation' => $operation, 'location' => $child->id, 'item' => $item->id]))->assertOk()->getContent();
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        foreach (['item_id' => $item->id, 'location_id' => $child->id] as $field => $id) {
            expect($xpath->query('//select[@name="'.$field.'"]/option[@selected and @value="'.$id.'"]')->length)->toBe(1);
        }
    }
    $location->assertSee(route('transfers.create', ['from_location_id' => $child->id]), false)->assertSee(route('stocktakes.create', ['location' => $child->id]), false);
    $itemPage->assertSee(route('transfers.create', ['item' => $item->id]), false)->assertSee(route('stocktakes.create', ['item' => $item->id]), false);
    $this->get(route('stocktakes.create', ['location' => $child->id, 'item' => $item->id]))->assertOk()->assertViewHas('location', fn ($location) => $location->id === $child->id)->assertViewHas('item', fn ($record) => $record->id === $item->id);
});

test('stocktake header retains its metadata notes totals and printable report', function () {
    $entry = StocktakeEntry::factory()->create();
    $session = $entry->stocktake;
    $this->get(route('stocktakes.show', $session))->assertOk()->assertSee('1 item counted, 0 discrepancies')->assertSee('Completed')->assertSee('Recorded by')->assertSee($session->user->name)->assertSee($session->reason)->assertSee('Print report');
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $observation = app(StockManager::class)->count($item, $session->location, '1.2500', '0', null, 'Fictional count', auth()->user(), (string) Str::uuid());
    StocktakeEntry::factory()->create(['stocktake_id' => $session->id, 'item_id' => $item->id, 'stock_count_id' => $observation->id]);
    $this->get(route('stocktakes.show', $session))->assertOk()->assertSee('2 items counted, 1 discrepancy')->assertSee('1.25')->assertDontSee('@endif');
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
    $page = $this->get(route('locations.snapshot', $location))->assertOk()->assertSee('Not set')->assertDontSee('Below minimum');
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect(trim($xpath->query('//td[@data-label="To minimum"]')->item(0)->textContent))->toBe('Not set');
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
