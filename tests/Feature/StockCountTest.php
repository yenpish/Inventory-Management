<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->item = Item::factory()->create(['tracking_type' => 'stock']);
    $this->location = Location::factory()->create();
});

test('physical count previews exact discrepancy and preserves adjustment and observation history', function () {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->location, '10.5000', $this->admin);
    $this->actingAs($this->admin);
    $data = ['item_id' => $this->item->id, 'location_id' => $this->location->id, 'counted_quantity' => '8.2501', 'minimum_quantity' => '9', 'reason' => 'Fictional weekly count', 'submission_key' => (string) Str::uuid()];
    $this->post(route('counts.preview'), $data)->assertOk()->assertSee('-2.2499')->assertSee('Confirm count');
    $this->assertDatabaseCount('stock_counts', 0);
    $this->post(route('counts.store'), [...$data, 'expected_quantity' => '10.5000'])->assertSessionHasNoErrors();
    $count = StockCount::sole();
    expect($count->recorded_quantity)->toBe('10.5000')->and($count->counted_quantity)->toBe('8.2501')->and($count->difference)->toBe('-2.2499');
    expect($count->movement->type)->toBe('adjustment')->and($count->movement->reason)->toBe('Fictional weekly count');
    expect($count->user->id)->toBe($this->admin->id)->and($this->item->stockBalances()->sole()->quantity)->toBe('8.2501');
    $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->assertSee($this->item->name);
    $this->get(route('counts.index'))->assertOk()->assertSee('Fictional weekly count');
    $this->post(route('counts.store'), [...$data, 'expected_quantity' => '10.5000'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No stock changed.');
    $this->assertDatabaseCount('stock_counts', 1);
    $this->assertDatabaseCount('stock_movements', 2);
    expect(fn () => $count->delete())->toThrow(LogicException::class);
});

test('matching zero count records an observation without a zero quantity movement', function () {
    $manager = app(StockManager::class);
    $count = $manager->count($this->item, $this->location, '0', '0', null, 'Opening count', $this->admin, (string) Str::uuid());
    expect($count->movement_id)->toBeNull()->and($count->difference)->toBe('0.0000');
    expect($this->item->stockBalances()->sole()->quantity)->toBe('0.0000');
    $this->assertDatabaseCount('stock_movements', 0);
});

test('count rejects stale confirmation and changed retries without overwriting stock', function () {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->location, '5');
    expect(fn () => $manager->count($this->item, $this->location, '2', '0', null, 'Count', $this->admin, (string) Str::uuid()))->toThrow(ValidationException::class);
    $key = (string) Str::uuid();
    $manager->count($this->item, $this->location, '2', '5', null, 'Count', $this->admin, $key);
    expect(fn () => $manager->count($this->item, $this->location, '3', '5', null, 'Count', $this->admin, $key))->toThrow(ValidationException::class);
    expect($this->item->stockBalances()->sole()->quantity)->toBe('2.0000');
});

test('counts reject unsupported quantities', function (mixed $quantity) {
    expect(fn () => app(StockManager::class)->count($this->item, $this->location, $quantity, '0', null, 'Count', $this->admin, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['-1', '0.00001', '100000000000000', '1e2', 'abc', 1.25]);

test('counts reject archived inactive and asset references', function (string $state) {
    if ($state === 'asset') {
        $this->item->update(['tracking_type' => 'asset']);
    }
    if ($state === 'inactive') {
        $this->item->update(['is_active' => false]);
    }
    if ($state === 'archived item') {
        $this->item->delete();
    }
    if ($state === 'archived location') {
        $this->location->delete();
    }
    expect(fn () => app(StockManager::class)->count($this->item, $this->location, '0', '0', null, 'Count', $this->admin, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('stock_counts', 0);
})->with(['asset', 'inactive', 'archived item', 'archived location']);

test('count failure rolls back its balance adjustment and minimum', function () {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->location, '5');
    StockCount::creating(function (): never {
        throw new RuntimeException('Simulated failure');
    });
    expect(fn () => $manager->count($this->item, $this->location, '1', '5', '2', 'Count', $this->admin, (string) Str::uuid()))->toThrow(RuntimeException::class);
    expect($this->item->stockBalances()->sole()->quantity)->toBe('5.0000')->and($this->item->stockBalances()->sole()->minimum_quantity)->toBeNull();
    $this->assertDatabaseCount('stock_movements', 1);
});

test('viewers can read counts but cannot preview or confirm them and required input is validated', function () {
    $this->get(route('counts.index'))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get(route('counts.index'))->assertOk();
    $this->get(route('counts.create'))->assertForbidden();
    $this->post(route('counts.preview'), [])->assertForbidden();
    $this->post(route('counts.store'), [])->assertForbidden();
    $this->actingAs($this->admin)->post(route('counts.store'), [])->assertSessionHasErrors(['item_id', 'location_id', 'counted_quantity', 'expected_quantity', 'reason', 'submission_key']);
});

test('count forms reuse a saved minimum without asking staff to enter it again', function () {
    app(StockManager::class)->count($this->item, $this->location, '2', '0', '3.5', 'Opening count', $this->admin, (string) Str::uuid());
    $this->actingAs($this->admin)->get(route('counts.create', ['item' => $this->item->id, 'location' => $this->location->id]))->assertOk()->assertSee('value="3.5"', false)->assertViewHas('minimums', fn ($minimums): bool => $minimums[$this->item->id.':'.$this->location->id] === '3.5');
});
