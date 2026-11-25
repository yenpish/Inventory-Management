<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockTransfer;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->item = Item::factory()->create(['tracking_type' => 'stock']);
    $this->from = Location::factory()->create();
    $this->to = Location::factory()->create();
});
test('branch distribution transfers exact quantities and visibly links both movement records', function () {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->from, '10.5000');
    $data = ['item_id' => $this->item->id, 'from_location_id' => $this->from->id, 'to_location_id' => $this->to->id, 'quantity' => '2.2501', 'reason' => 'Branch replenishment', 'reference' => 'FIC-TRF-1', 'submission_key' => (string) Str::uuid()];
    $this->actingAs($this->actor)->get(route('transfers.create'))->assertOk();
    $this->post(route('transfers.store'), $data)->assertSessionHasNoErrors();
    $transfer = StockTransfer::sole();
    expect($this->item->stockBalances()->where('location_id', $this->from->id)->sole()->quantity)->toBe('8.2499');
    expect($this->item->stockBalances()->where('location_id', $this->to->id)->sole()->quantity)->toBe('2.2501');
    expect($transfer->issueMovement->quantity_change)->toBe('-2.2501')->and($transfer->receiptMovement->quantity_change)->toBe('2.2501');
    $this->get(route('movements.index', ['type' => 'transfer']))->assertOk()->assertSee('Transfer #'.$transfer->id)->assertSee('Transfer out')->assertSee('Transfer in')->assertSee('FIC-TRF-1');
    $this->post(route('transfers.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No stock changed.');
    $this->post(route('transfers.store'), [...$data, 'quantity' => '1'])->assertSessionHasErrors('submission_key');
    $this->assertDatabaseCount('stock_movements', 3);
    expect(fn () => $transfer->delete())->toThrow(LogicException::class);
});
test('insufficient stock inactive destinations and overflow roll back both sides', function (string $failure) {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->from, '5');
    if ($failure === 'inactive') {
        $this->to->update(['is_active' => false]);
    }
    if ($failure === 'overflow') {
        $manager->receive($this->item, $this->to, '99999999999999.9999');
    }
    $before = $this->item->stockMovements()->count();
    expect(fn () => $manager->transfer($this->item, $this->from, $this->to, $failure === 'insufficient' ? '6' : '1', 'Demo move', null, $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect($this->item->stockBalances()->where('location_id', $this->from->id)->sole()->quantity)->toBe('5.0000');
    expect($this->item->stockMovements()->count())->toBe($before);
    $this->assertDatabaseCount('stock_transfers', 0);
})->with(['insufficient', 'inactive', 'overflow']);
test('transfer metadata failure rolls back the source destination and movement history', function () {
    $manager = app(StockManager::class);
    $manager->receive($this->item, $this->from, '5');
    StockTransfer::creating(function (): never {
        throw new RuntimeException('Simulated failure');
    });
    expect(fn () => $manager->transfer($this->item, $this->from, $this->to, '1', 'Demo', null, $this->actor, (string) Str::uuid()))->toThrow(RuntimeException::class);
    expect($this->item->stockBalances()->sole()->quantity)->toBe('5.0000');
    $this->assertDatabaseCount('stock_movements', 1);
});
test('transfer validation excludes zero negative fractional overflow float and asset inputs', function (mixed $quantity) {
    expect(fn () => app(StockManager::class)->transfer($this->item, $this->from, $this->to, $quantity, 'Demo', null, $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['0', '-1', '1.00001', '100000000000000', 1.25]);
test('transfers are administrator only and reject invalid locations and asset items', function () {
    $this->get(route('transfers.create'))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create())->post(route('transfers.store'), [])->assertForbidden();
    $this->actingAs($this->actor)->post(route('transfers.store'), [])->assertSessionHasErrors(['item_id', 'from_location_id', 'to_location_id', 'quantity', 'reason', 'submission_key']);
    $asset = Item::factory()->create(['tracking_type' => 'asset']);
    expect(fn () => app(StockManager::class)->transfer($asset, $this->from, $this->to, '1', 'Demo', null, $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect(fn () => app(StockManager::class)->transfer($this->item, $this->from, $this->from, '1', 'Demo', null, $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
});
