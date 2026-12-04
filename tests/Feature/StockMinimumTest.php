<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use App\StocktakeManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->balance = StockBalance::factory()->create(['quantity' => '7', 'minimum_quantity' => '10']);
    $this->url = route('minimums.edit', ['item' => $this->balance->item_id, 'location' => $this->balance->location_id]);
});

test('minimum pages and writes are administrator only while viewers can inspect thresholds', function () {
    $this->get($this->url)->assertRedirectToRoute('login');
    $this->put(route('minimums.update'))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get($this->url)->assertForbidden();
    $this->put(route('minimums.update'))->assertForbidden();
    $this->get(route('balances.index'))->assertOk()->assertSee('10')->assertDontSee('Edit minimum')->assertDontSee('Set minimum');
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000');
});

test('opening and cancelling the minimum form does not create positions or record operations', function () {
    $this->actingAs($this->actor);
    $this->get(route('minimums.edit'))->assertOk()->assertSee('Show stock position');
    $this->get($this->url)->assertOk()->assertSee('Recorded:')->assertSee('name="_token"', false)->assertSee('value="10"', false)->assertSee(route('balances.index', ['item' => $this->balance->item_id, 'location' => $this->balance->location_id]));
    $other = Location::factory()->create();
    $this->get(route('minimums.edit', ['item' => $this->balance->item_id, 'location' => $other->id]))->assertOk()->assertSee('Creates a stock position at 0');
    $this->get(route('balances.index'))->assertOk();
    $this->assertDatabaseCount('stock_balances', 1);
    $this->assertDatabaseCount('record_operations', 0);
    expect($this->balance->fresh()->quantity)->toBe('7.0000');
});

test('editing a minimum changes the shortage without changing quantities counts or history', function () {
    $this->actingAs($this->actor);
    $stock = app(StockManager::class);
    $stock->count($this->balance->item, $this->balance->location, '7', '7', '10', 'Fictional count', $this->actor, (string) Str::uuid());
    $other = StockBalance::factory()->create(['item_id' => $this->balance->item_id, 'quantity' => '2', 'minimum_quantity' => '3']);
    $history = DB::table('stock_counts')->get()->toJson();
    expect($this->balance->shortage())->toBe('3');
    $token = $this->get($this->url)->assertOk()->viewData('token');
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15', 'quantity' => '999', 'item_id' => $other->item_id])->assertSessionHasNoErrors()->assertRedirectToRoute('balances.index', ['item' => $this->balance->item_id, 'location' => $this->balance->location_id]);
    expect($this->balance->fresh()->quantity)->toBe('7.0000')->and($this->balance->fresh()->shortage())->toBe('8');
    expect($other->fresh()->quantity)->toBe('2.0000')->and($other->fresh()->minimum_quantity)->toBe('3.0000');
    expect(DB::table('stock_counts')->get()->toJson())->toBe($history);
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('stocktakes', 0);
    $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertSee('To minimum: 8');
});

test('a new minimum creates one zero position without fabricating stock transactions or counts', function () {
    $this->actingAs($this->actor);
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    $token = $this->get(route('minimums.edit', ['item' => $item->id, 'location' => $location->id]))->assertOk()->viewData('token');
    $data = ['token' => $token, 'minimum_quantity' => '2.1234'];
    $this->put(route('minimums.update'), $data)->assertSessionHasNoErrors();
    $this->put(route('minimums.update'), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already saved. No minimum changed.');
    $balance = $item->stockBalances()->sole();
    expect($balance->quantity)->toBe('0.0000')->and($balance->minimum_quantity)->toBe('2.1234')->and($balance->shortage())->toBe('2.1234');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stocktakes', 0);
});

test('minimums accept exact decimal boundaries zero and explicit removal', function (?string $minimum, ?string $expected) {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => $minimum])->assertSessionHasNoErrors();
    expect($this->balance->fresh()->minimum_quantity)->toBe($expected)->and($this->balance->fresh()->quantity)->toBe('7.0000');
})->with([['0.0001', '0.0001'], ['8.2500', '8.2500'], ['0', '0.0000'], [null, null]]);

test('maximum minimum reaches the database as an exact decimal string', function () {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $bindings = [];
    DB::listen(function (QueryExecuted $query) use (&$bindings): void {
        if (str_starts_with($query->sql, 'update') && str_contains($query->sql, 'stock_balances')) {
            $bindings = $query->bindings;
        }
    });
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '99999999999999.9999'])->assertSessionHasNoErrors();
    expect($bindings)->toContain('99999999999999.9999');
    expect($this->balance->fresh()->quantity)->toBe('7.0000');
});

test('minimums reject invalid quantities without changing a stock position', function (mixed $minimum) {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $this->from($this->url)->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => $minimum])->assertSessionHasErrors('minimum_quantity');
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000')->and($this->balance->fresh()->quantity)->toBe('7.0000');
    $this->assertDatabaseCount('record_operations', 0);
})->with(['-1', '1.00001', '1e3', '100000000000000', 'text', '1,000', ['not a number']]);

test('missing minimum cannot silently clear a threshold and an empty new position requires a minimum', function () {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => $token])->assertSessionHasErrors('minimum_quantity');
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $token = $this->get(route('minimums.edit', ['item' => $item->id, 'location' => $this->balance->location_id]))->viewData('token');
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => null])->assertSessionHasErrors('minimum_quantity');
    $this->assertDatabaseCount('stock_balances', 1);
});

test('stale forms and changed detail retries cannot overwrite later minimum changes', function () {
    $this->actingAs($this->actor);
    $first = $this->get($this->url)->viewData('token');
    $stale = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => $first, 'minimum_quantity' => '15'])->assertSessionHasNoErrors();
    $this->put(route('minimums.update'), ['token' => $stale, 'minimum_quantity' => '20'])->assertSessionHasErrors('minimum_quantity');
    $next = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => $next, 'minimum_quantity' => '30'])->assertSessionHasNoErrors();
    $this->put(route('minimums.update'), ['token' => $first, 'minimum_quantity' => '15'])->assertSessionHasNoErrors();
    $this->put(route('minimums.update'), ['token' => $first, 'minimum_quantity' => '99'])->assertSessionHasErrors('operation');
    expect($this->balance->fresh()->minimum_quantity)->toBe('30.0000');
    $this->assertDatabaseCount('record_operations', 2);
});

test('stock changes after opening a minimum form are preserved including first receipts', function (bool $newPosition) {
    $this->actingAs($this->actor);
    $item = $newPosition ? Item::factory()->create(['tracking_type' => 'stock']) : $this->balance->item;
    $location = $this->balance->location;
    $token = $this->get(route('minimums.edit', ['item' => $item->id, 'location' => $location->id]))->viewData('token');
    app(StockManager::class)->receive($item, $location, '2', $this->actor);
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15'])->assertSessionHasNoErrors();
    expect($item->stockBalances()->sole()->quantity)->toBe($newPosition ? '2.0000' : '9.0000');
    $this->assertDatabaseCount('stock_movements', 1);
    $this->assertDatabaseCount('stock_counts', 0);
})->with([true, false]);

test('minimum writes recheck item and location eligibility', function (string $change) {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $record = str_contains($change, 'item') ? $this->balance->item : $this->balance->location;
    if (str_starts_with($change, 'archive')) {
        $record->delete();
    } elseif ($change === 'asset item') {
        $record->update(['tracking_type' => 'asset']);
    } else {
        $record->update(['is_active' => false]);
    }
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15'])->assertSessionHasErrors('minimum_quantity');
    $this->get($this->url)->assertNotFound();
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000');
})->with(['inactive item', 'inactive location', 'archive item', 'archive location', 'asset item']);

test('tokens cannot be forged used by another actor or borrowed from another operation', function () {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => 'forged', 'minimum_quantity' => '15'])->assertSessionHasErrors('operation');
    $wrongPurpose = app(RecordBatchManager::class)->seal($this->actor, ['purpose' => 'stocktake']);
    $this->put(route('minimums.update'), ['token' => $wrongPurpose, 'minimum_quantity' => '15'])->assertStatus(422);
    $this->actingAs(User::factory()->administrator()->create());
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15'])->assertSessionHasErrors('operation');
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000');
});

test('a minimum change invalidates an older stocktake review without partial counting', function () {
    $this->actingAs($this->actor);
    $operations = app(RecordBatchManager::class);
    $stocktakes = app(StocktakeManager::class);
    $scope = $stocktakes->preview($this->balance->location, [$this->balance->item_id => '6'], 'Fictional physical check');
    $scope = $operations->open($this->actor, $operations->seal($this->actor, $scope));
    $token = $this->get($this->url)->viewData('token');
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15'])->assertSessionHasNoErrors();
    expect(fn () => $stocktakes->confirm($this->actor, $scope))->toThrow(ValidationException::class);
    expect($this->balance->fresh()->quantity)->toBe('7.0000')->and($this->balance->fresh()->minimum_quantity)->toBe('15.0000');
    $this->assertDatabaseCount('stocktakes', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('ledger failure rolls back the threshold change', function () {
    $this->actingAs($this->actor);
    $token = $this->get($this->url)->viewData('token');
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'record_operations')) {
            throw new RuntimeException('Simulated ledger failure');
        }
    });
    $this->put(route('minimums.update'), ['token' => $token, 'minimum_quantity' => '15'])->assertStatus(500);
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000');
    $this->assertDatabaseCount('record_operations', 0);
});

test('minimum form keeps filters and the explicit input limit without accepting redirect destinations', function () {
    $this->actingAs($this->actor);
    $filters = ['q' => $this->balance->item->code, 'balance' => 'low'];
    $url = route('minimums.edit', ['item' => $this->balance->item_id, 'location' => $this->balance->location_id, 'return_filters' => $filters]);
    $page = $this->get($url)->assertOk()->assertSee(route('balances.index', $filters));
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//input[@name="minimum_quantity" and @maxlength="19"]')->length)->toBe(1);
    $this->put(route('minimums.update'), ['token' => $page->viewData('token'), 'minimum_quantity' => '15', 'return_url' => 'https://example.invalid'])->assertRedirectToRoute('balances.index', $filters);
    $this->get(route('minimums.edit', ['return_filters' => ['url' => 'https://example.invalid']]))->assertSessionHasErrors('return_filters');
});
