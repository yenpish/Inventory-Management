<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\Stocktake;
use App\Models\StocktakeEntry;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use App\StocktakeManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

test('multi item stocktake records zero matching and fractional observations while blank items stay uncounted', function () {
    $location = Location::factory()->create();
    $items = Item::factory()->count(4)->create(['tracking_type' => 'stock', 'unit_of_measure' => 'metre']);
    $stock = app(StockManager::class);
    foreach (['10.5', '5', '7', '2'] as $index => $quantity) {
        $stock->receive($items[$index], $location, $quantity, $this->admin);
    }
    $stock->count($items[0], $location, '10.5', '10.5', '12', 'Set threshold', $this->admin, (string) Str::uuid());
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk()->assertSee('Physical count')->assertSee('metre')->assertSee('Not counted');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional month end check', 'counts' => [$items[0]->id => '8.2501', $items[1]->id => '5', $items[2]->id => '', $items[3]->id => '0']])->assertOk()->assertSee('3 counted')->assertSee('2 discrepancies')->assertSee('-2.2499');
    $payload = ['token' => $preview->viewData('token')];
    $this->post(route('stocktakes.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('stocktakes.store'), $payload)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stocktakes', 1);
    $this->assertDatabaseCount('stocktake_entries', 3);
    $this->assertDatabaseCount('stock_counts', 4);
    $this->assertDatabaseCount('stock_movements', 6);
    expect($items[0]->stockBalances()->sole()->quantity)->toBe('8.2501');
    expect($items[0]->stockBalances()->sole()->minimum_quantity)->toBe('12.0000');
    expect($items[2]->stockBalances()->sole()->quantity)->toBe('7.0000');
    expect($items[3]->stockBalances()->sole()->quantity)->toBe('0.0000');
    $this->get(route('stocktakes.show', Stocktake::sole()))->assertOk()->assertSee('Print report')->assertSee('Fictional month end check')->assertSee('8.2501')->assertSee($this->admin->name);
});

test('stale later item rolls back the whole stocktake including an earlier adjustment and the session', function () {
    $location = Location::factory()->create();
    $items = Item::factory()->count(2)->create(['tracking_type' => 'stock']);
    foreach ($items as $item) {
        app(StockManager::class)->receive($item, $location, '5', $this->admin);
    }
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional stocktake', 'counts' => [$items[0]->id => '4', $items[1]->id => '3']])->assertOk();
    app(StockManager::class)->issue($items[1], $location, '1', $this->admin);
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('counts');
    expect($items[0]->stockBalances()->sole()->quantity)->toBe('5.0000');
    $this->assertDatabaseCount('stocktakes', 0);
    $this->assertDatabaseCount('stocktake_entries', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 3);
});

test('stocktake rejects changed minimums and changed replay details without partial writes', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $stock = app(StockManager::class);
    $stock->receive($item, $location, '5');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional check', 'counts' => [$item->id => '4']])->assertOk();
    $stock->count($item, $location, '5', '5', '6', 'Minimum revised', $this->admin, (string) Str::uuid());
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('counts');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional check', 'counts' => [$item->id => '4']])->assertOk();
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasNoErrors();
    $scope = app(RecordBatchManager::class)->open($this->admin, $preview->viewData('token'));
    $scope['rows'][0]['counted_quantity'] = '1.0000';
    expect(fn () => app(StocktakeManager::class)->confirm($this->admin, $scope))->toThrow(ValidationException::class);
    expect($item->stockBalances()->sole()->quantity)->toBe('4.0000');
});

test('stocktake validates blank negative and excessive precision counts and rejects another locations item', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $location, '5');
    $base = ['location_id' => $location->id, 'reason' => 'Fictional check'];
    $this->post(route('stocktakes.preview'), [...$base, 'counts' => [$item->id => '']])->assertSessionHasErrors('counts');
    foreach (['-1', '1.00001', '1e3'] as $quantity) {
        $this->post(route('stocktakes.preview'), [...$base, 'counts' => [$item->id => $quantity]])->assertSessionHasErrors('counted_quantity');
    }
    $this->post(route('stocktakes.preview'), [...$base, 'counts' => ['0'.$item->id => '1', $item->id => '2']])->assertSessionHasErrors('counts');
    $other = Location::factory()->create();
    $this->post(route('stocktakes.preview'), [...$base, 'location_id' => $other->id, 'counts' => [$item->id => '1']])->assertSessionHasErrors('counts');
    $location->update(['is_active' => false]);
    $this->post(route('stocktakes.preview'), [...$base, 'counts' => [$item->id => '1']])->assertSessionHasErrors('location_id');
});

test('viewer can inspect immutable stocktake evidence but cannot start preview or confirm', function () {
    $entry = StocktakeEntry::factory()->create();
    $session = $entry->stocktake;
    expect(fn () => $session->update(['reason' => 'Rewritten']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    $this->actingAs(User::factory()->create());
    $this->get(route('stocktakes.index'))->assertOk()->assertDontSee('Count stock');
    $this->get(route('stocktakes.show', $session))->assertOk()->assertSee('Print report');
    $this->get(route('stocktakes.create'))->assertForbidden();
    $this->post(route('stocktakes.preview'), [])->assertForbidden();
    $this->post(route('stocktakes.store'), [])->assertForbidden();
});

test('new and reviewed count worksheets identify their loaded location and protect reloads', function () {
    $location = Location::factory()->create(['name' => 'Fictional original room']);
    Location::factory()->create(['name' => 'Fictional next room']);
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $location, '5', $this->admin);
    $initial = $this->get(route('stocktakes.create', ['location' => $location->id, 'item' => $item->id]))->assertOk();
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts' => [$item->id => '0'], 'reason' => 'Fictional count to review'])->assertOk();
    $edited = $this->post(route('stocktakes.edit'), ['token' => $preview->viewData('token')])->assertOk();

    foreach ([$initial, $edited] as $page) {
        $page->assertSee('Location to load')->assertSee('Counting at')->assertSee($location->name)
            ->assertSee('Show items')->assertSee('Discard entered counts?')->assertSee('Entered counts and the reason will be cleared.');
        $document = new DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new DOMXPath($document);
        $loader = $xpath->query('//form[@data-count-load]')->item(0);
        expect($loader->getAttribute('method'))->toBe('GET');
        expect($loader->getAttribute('action'))->toBe(route('stocktakes.create'));
        expect($loader->getAttribute('data-loaded-location'))->toBe((string) $location->id);
        expect($xpath->query('//select[@data-count-location]/option[@selected]')->item(0)->getAttribute('value'))->toBe((string) $location->id);
        expect($xpath->query('//form[@data-count-worksheet]/input[@name="location_id"]')->item(0)->getAttribute('value'))->toBe((string) $location->id);
        expect($xpath->query('//dialog[@data-count-location-confirm]/form[@method="dialog"]/button[@value="cancel" and @autofocus]')->length)->toBe(1);
        expect($xpath->query('//dialog[@data-count-location-confirm]/form/button[@value="reload"]')->length)->toBe(1);
    }
    $edited->assertSee('value="0.0000"', false)->assertSee('Fictional count to review');
    $this->assertDatabaseCount('stock_counts', 0);
    expect($item->stockBalances()->sole()->quantity)->toBe('5.0000');
});
