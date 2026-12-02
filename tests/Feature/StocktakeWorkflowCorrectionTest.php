<?php

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

test('a location with over two hundred fields accepts a few counts and preserves explicit zero', function () {
    $location = Location::factory()->create();
    $category = ItemCategory::factory()->create();
    $items = Item::factory()->count(205)->create(['tracking_type' => 'stock', 'item_category_id' => $category->id]);
    foreach ($items as $item) {
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '10.0000']);
    }
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk();
    $counts = array_fill_keys($items->modelKeys(), '');
    $counts[$items[0]->id] = '8.25';
    $counts[$items[1]->id] = '0';
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts' => $counts, 'reason' => 'Fictional large location check'])->assertOk();
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasNoErrors();
    expect($items[0]->stockBalances()->sole()->quantity)->toBe('8.2500');
    expect($items[1]->stockBalances()->sole()->quantity)->toBe('0.0000');
    expect($items[204]->stockBalances()->sole()->quantity)->toBe('10.0000');
    $this->assertDatabaseCount('stocktake_entries', 2);
    $this->assertDatabaseCount('stock_counts', 2);
    $all = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts_payload' => json_encode(array_fill_keys($items->modelKeys(), '10')), 'reason' => 'Fictional complete count'])->assertOk();
    $this->post(route('stocktakes.store'), ['token' => $all->viewData('token')])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stocktake_entries', 207);
});

test('listing validation errors are announced exactly once', function (string $name) {
    $this->from(route($name))->get(route($name, ['q' => str_repeat('x', 101)]))->assertSessionHasErrors('q');
    $message = session('errors')->first('q');
    $page = $this->withCookie(config('session.cookie'), session()->getId())->get(route($name))->assertOk();
    expect(substr_count($page->getContent(), e($message)))->toBe(1);
})->with(['items.index', 'categories.index', 'locations.index', 'equipment.index', 'deleted-records.index']);

test('editing fifteen reviewed counts retains all entries and recalculates against fresh stock', function () {
    $location = Location::factory()->create();
    $items = Item::factory()->count(15)->create(['tracking_type' => 'stock']);
    foreach ($items as $item) {
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '10']);
    }
    $counts = array_fill_keys($items->modelKeys(), '12');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional fifteen-item count', 'counts' => $counts])->assertOk();
    $edited = $this->post(route('stocktakes.edit'), ['token' => $preview->viewData('token')])->assertOk();
    expect($edited->viewData('draft')['reason'])->toBe('Fictional fifteen-item count');
    expect($edited->viewData('location')->id)->toBe($location->id);
    expect($edited->viewData('draft')['counts'])->toHaveCount(15);
    foreach ($items as $item) {
        expect($edited->viewData('draft')['counts'][$item->id])->toBe('12.0000');
    }
    app(StockManager::class)->receive($items[0], $location, '1', $this->admin);
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('counts');
    $this->assertDatabaseCount('stock_counts', 0);
    $counts[$items[0]->id] = '21';
    $review = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'reason' => 'Fictional fifteen-item count', 'counts_payload' => json_encode($counts)])->assertOk();
    expect($review->viewData('scope')['rows'][0]['recorded_quantity'])->toBe('11.0000');
    $this->post(route('stocktakes.store'), ['token' => $review->viewData('token')])->assertSessionHasNoErrors();
    expect($items[0]->stockBalances()->sole()->quantity)->toBe('21.0000');
    expect($items[14]->stockBalances()->sole()->quantity)->toBe('12.0000');
    $this->assertDatabaseCount('stocktake_entries', 15);
});

test('single item edit retains quantities reason and minimum and reruns preview before saving', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '5', $this->admin);
    $data = ['item_id' => $item->id, 'location_id' => $place->id, 'counted_quantity' => '12', 'minimum_quantity' => '3.125', 'reason' => 'Fictional item check', 'submission_key' => (string) Str::uuid()];
    $preview = $this->post(route('counts.preview'), $data)->assertOk();
    $edit = $this->post(route('counts.edit'), ['edit_token' => $preview->viewData('editToken')])->assertOk();
    expect($edit->viewData('draft'))->toMatchArray($data);
    expect($edit->viewData('submissionKey'))->not->toBe($data['submission_key']);
    $data['counted_quantity'] = '21';
    $data['submission_key'] = $edit->viewData('submissionKey');
    $review = $this->post(route('counts.preview'), $data)->assertOk();
    expect($review->viewData('preview')['difference'])->toBe('16.0000');
    $this->post(route('counts.store'), [...$data, 'expected_quantity' => '5.0000'])->assertSessionHasNoErrors();
    expect($item->stockBalances()->sole()->minimum_quantity)->toBe('3.1250');
    $this->assertDatabaseCount('stock_counts', 1);
});

test('edit scopes reject tampering other users expiry and viewer access', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '5');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $place->id, 'counts' => [$item->id => '4'], 'reason' => 'Fictional scope'])->assertOk();
    $payload = ['token' => $preview->viewData('token')];
    $this->post(route('stocktakes.edit'), ['token' => 'tampered'])->assertSessionHasErrors('operation');
    $this->actingAs(User::factory()->administrator()->create())->post(route('stocktakes.edit'), $payload)->assertSessionHasErrors('operation');
    $this->actingAs($this->admin);
    $this->travel(31)->minutes();
    $this->post(route('stocktakes.edit'), $payload)->assertSessionHasErrors('operation');
    $this->travelBack();
    $this->actingAs(User::factory()->create())->post(route('stocktakes.edit'), $payload)->assertForbidden();
    $this->post(route('counts.edit'), ['edit_token' => 'anything'])->assertForbidden();
});

test('packed counts enforce the same precision and item ownership rules', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '5');
    $base = ['location_id' => $place->id, 'reason' => 'Fictional packed count'];
    $this->post(route('stocktakes.preview'), [...$base, 'counts_payload' => '{broken'])->assertSessionHasErrors('counts_payload');
    $this->post(route('stocktakes.preview'), [...$base, 'counts_payload' => json_encode([$item->id => 1.25])])->assertSessionHasErrors('counts.'.$item->id);
    $this->post(route('stocktakes.preview'), [...$base, 'counts_payload' => json_encode([$item->id => '1.00001'])])->assertSessionHasErrors('counted_quantity');
    $this->assertDatabaseCount('stock_counts', 0);
});

test('stale confirmation returns to an editable worksheet with one error and preserved quantities', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '5');
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $place->id, 'counts' => [$item->id => '4'], 'reason' => 'Fictional recovery check'])->assertOk();
    app(StockManager::class)->receive($item, $place, '1');
    $this->from(route('stocktakes.preview'))->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('counts');
    $message = session('errors')->first('counts');
    $page = $this->withCookie(config('session.cookie'), session()->getId())->get(route('stocktakes.preview'))->assertOk();
    expect($page->viewData('draft')['counts'][$item->id])->toBe('4.0000');
    expect(substr_count($page->getContent(), e($message)))->toBe(1);
    expect($item->stockBalances()->sole()->quantity)->toBe('6.0000');
    $this->assertDatabaseCount('stock_counts', 0);
});

test('invalid edited entries recover without losing other values or exposing malformed HTML', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '5');
    $this->from(url('/stocktakes/edit'))->post(route('stocktakes.preview'), ['location_id' => $place->id, 'counts_payload' => json_encode([$item->id => ['invalid']]), 'reason' => 'Fictional validation recovery'])->assertSessionHasErrors('counts.'.$item->id);
    $this->withCookie(config('session.cookie'), session()->getId())->get(url('/stocktakes/edit'))->assertOk()->assertSee('Fictional validation recovery')->assertDontSee('@endif');
    $this->assertDatabaseCount('stock_counts', 0);
});
