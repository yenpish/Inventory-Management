<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

test('admin catalogue tables expose working selection and direct row delete actions', function (string $kind, string $model) {
    $record = $model::factory()->create();
    $page = $this->get(route($kind === 'equipment' ? 'equipment.index' : $kind.'.index'))->assertOk()->assertSee('Actions')->assertSee('Delete selected records')->assertSee('data-select-all', false);
    $page->assertSee('Delete '.($record->name ?? $record->asset_tag));
    $page->assertDontSee('@endcan')->assertDontSee('@endif');
    $preview = $this->post(route('record-batches.preview'), ['kind' => $kind, 'ids' => [$record->id], 'action' => 'delete'])->assertOk()->assertSee('>Delete</button>', false);
    $this->post(route('record-batches.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'CONFIRM'])->assertSessionHasNoErrors();
    expect($model::withTrashed()->find($record->id)->removed_at)->not->toBeNull();
})->with([['categories', ItemCategory::class], ['items', Item::class], ['locations', Location::class], ['equipment', Equipment::class]]);

test('recoverable location deletion preserves history at other locations', function () {
    $unused = Location::factory()->create();
    $used = Location::factory()->create();
    $outside = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $used, '1');
    app(StockManager::class)->receive($item, $outside, '1');
    $preview = $this->post(route('record-batches.preview'), ['kind' => 'locations', 'ids' => [$unused->id, $used->id], 'action' => 'delete'])->assertOk()->assertSee('>Delete</button>', false);
    $this->post(route('record-batches.store'), ['token' => $preview->viewData('token')])->assertSessionHasNoErrors();
    expect($unused->fresh())->not->toBeNull();
    expect($used->fresh())->not->toBeNull();
    $this->assertDatabaseCount('record_operations', 1);
    $this->assertDatabaseCount('stock_movements', 2);
    expect($used->fresh()->removed_at)->not->toBeNull();
    expect($outside->fresh()->removed_at)->toBeNull();
});

test('bulk archive restore and old form replays do not repeat completed intent', function () {
    $records = ItemCategory::factory()->count(2)->create();
    $payload = ['kind' => 'categories', 'ids' => $records->modelKeys(), 'action' => 'archive'];
    $preview = $this->post(route('record-batches.preview'), $payload)->assertOk();
    $archive = ['token' => $preview->viewData('token'), 'confirmation' => 'CONFIRM'];
    $this->post(route('record-batches.store'), $archive)->assertSessionHasNoErrors();
    expect(ItemCategory::onlyTrashed()->count())->toBe(2);
    $restore = $this->post(route('record-batches.preview'), [...$payload, 'action' => 'restore'])->assertOk();
    $this->post(route('record-batches.store'), ['token' => $restore->viewData('token'), 'confirmation' => 'CONFIRM'])->assertSessionHasNoErrors();
    $this->post(route('record-batches.store'), $archive)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already completed. Nothing changed.');
    expect(ItemCategory::count())->toBe(2);
    $scope = app(RecordBatchManager::class)->open($this->admin, $archive['token']);
    $scope['action'] = 'delete';
    expect(fn () => app(RecordBatchManager::class)->confirm($this->admin, $scope))->toThrow(ValidationException::class);
});

test('changed or forged confirmations and missing selection cannot change records', function () {
    $record = ItemCategory::factory()->create();
    $this->post(route('record-batches.preview'), ['kind' => 'categories', 'action' => 'delete', 'ids' => []])->assertSessionHasErrors('ids');
    $preview = $this->post(route('record-batches.preview'), ['kind' => 'categories', 'action' => 'delete', 'ids' => [$record->id]])->assertOk();
    $record->update(['name' => 'Changed after review']);
    $this->post(route('record-batches.store'), ['token' => $preview->viewData('token'), 'confirmation' => 'CONFIRM'])->assertSessionHasErrors('operation');
    $this->post(route('record-batches.store'), ['token' => 'forged', 'confirmation' => 'CONFIRM'])->assertSessionHasErrors('operation');
    $archive = $this->post(route('record-batches.preview'), ['kind' => 'categories', 'action' => 'archive', 'ids' => [$record->id]])->assertOk();
    $this->post(route('record-batches.store'), ['token' => $archive->viewData('token'), 'confirmation' => 'wrong'])->assertSessionHasErrors('confirmation');
    expect($record->fresh())->not->toBeNull();
});

test('viewer cannot preview or submit cleanup and cannot see selection controls', function () {
    ItemCategory::factory()->create();
    $this->actingAs(User::factory()->create());
    $this->get(route('categories.index'))->assertOk()->assertDontSee('Delete selected records')->assertDontSee('data-record-select', false);
    $this->post(route('record-batches.preview'), [])->assertForbidden();
    $this->post(route('record-batches.store'), [])->assertForbidden();
});

test('a mid batch failure rolls back earlier deletions and the replay ledger', function () {
    $records = ItemCategory::factory()->count(2)->create();
    $manager = app(RecordBatchManager::class);
    $review = $manager->review($this->admin, 'categories', $records->modelKeys(), 'delete');
    $scope = $manager->open($this->admin, $review['token']);
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'item_categories')) {
            throw new RuntimeException('Simulated second deletion failure');
        }
    });
    expect(fn () => $manager->confirm($this->admin, $scope))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('item_categories', 2);
    $this->assertDatabaseCount('record_operations', 0);
});

test('sealed cleanup confirmation cannot cross connection targets with the same database name', function () {
    $manager = app(RecordBatchManager::class);
    $token = $manager->seal($this->admin, ['purpose' => 'records']);
    config(['database.connections.sqlite.port' => '9999']);
    DB::purge('sqlite');
    expect(fn () => $manager->open($this->admin, $token))->toThrow(ValidationException::class);
});

test('returning to a batch preview after an error or reload offers safe recovery', function () {
    $this->get(route('record-batches.recover'))->assertRedirect(route('items.index'));
});
