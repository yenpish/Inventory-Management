<?php

use App\DeletedRecordManager;
use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

function moveToDeleted($test, string $kind, array $ids): void
{
    $confirmation = $test->post(route('record-batches.preview'), ['kind' => $kind, 'ids' => $ids, 'action' => 'delete'])->assertOk()->assertDontSee('Type CONFIRM');
    $test->post(route('record-batches.store'), ['token' => $confirmation->viewData('token')])->assertSessionHasNoErrors();
}

function deletedConfirmation($test, array $keys, string $action = 'recover')
{
    return $test->post(route('deleted-records.preview'), ['records' => $keys, 'action' => $action])->assertOk();
}

test('delete is recoverable and an existing archive remains a separate classification', function () {
    $archived = Item::factory()->create(['name' => 'Archived stationery']);
    $archived->delete();
    $item = Item::factory()->create(['name' => 'Removed stationery']);
    moveToDeleted($this, 'items', [$item->id]);
    expect($item->fresh()->removed_at)->not->toBeNull();
    expect($archived->fresh()->removed_at)->toBeNull();
    $this->get(route('items.index', ['status' => 'all']))->assertDontSee('Removed stationery')->assertSee('Archived stationery');
    $this->get(route('deleted-records.index'))->assertSee('Removed stationery')->assertDontSee('Archived stationery');
    $restore = deletedConfirmation($this, ['items:'.$item->id]);
    $this->post(route('deleted-records.store'), ['token' => $restore->viewData('token')])->assertSessionHasNoErrors();
    expect($item->fresh()->removed_at)->toBeNull();
    expect($item->fresh()->trashed())->toBeFalse();
});

test('deleting and recovering an archived record retains its original archive timestamp', function () {
    $item = Item::factory()->create();
    $item->delete();
    $date = $item->fresh()->deleted_at->toDateTimeString();
    moveToDeleted($this, 'items', [$item->id]);
    expect($item->fresh()->archived_before_removal)->toBeTrue();
    $restore = deletedConfirmation($this, ['items:'.$item->id]);
    $this->post(route('deleted-records.store'), ['token' => $restore->viewData('token')])->assertSessionHasNoErrors();
    expect($item->fresh()->trashed())->toBeTrue();
    expect($item->fresh()->removed_at)->toBeNull();
    expect($item->fresh()->deleted_at->toDateTimeString())->toBe($date);
});

test('deleted stock is unavailable but its exact balance and movement history remain traceable', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $place = Location::factory()->create();
    app(StockManager::class)->receive($item, $place, '10.1250', $this->admin);
    moveToDeleted($this, 'items', [$item->id]);
    $this->get(route('balances.index'))->assertDontSee($item->code);
    $this->get(route('movements.index'))->assertSee($item->code)->assertSee('10.125')->assertSee('Deleted item')->assertDontSee('Archived item');
    expect(fn () => app(StockManager::class)->issue($item, $place, '1', $this->admin))->toThrow(ValidationException::class);
    expect($item->stockBalances()->sole()->quantity)->toBe('10.1250');
    $this->assertDatabaseCount('stock_movements', 1);
});

test('category deletion quarantines descendants and mixed restoration validates parents atomically', function () {
    $category = ItemCategory::factory()->create();
    $item = Item::factory()->create(['item_category_id' => $category->id, 'tracking_type' => 'asset']);
    $unit = Equipment::factory()->create(['item_id' => $item->id]);
    moveToDeleted($this, 'categories', [$category->id]);
    expect($unit->fresh()->removed_at)->not->toBeNull();
    $single = deletedConfirmation($this, ['equipment:'.$unit->id]);
    $this->post(route('deleted-records.store'), ['token' => $single->viewData('token')])->assertSessionHasErrors('operation');
    $bulk = deletedConfirmation($this, ['equipment:'.$unit->id, 'items:'.$item->id, 'categories:'.$category->id]);
    $this->post(route('deleted-records.store'), ['token' => $bulk->viewData('token')])->assertSessionHasNoErrors();
    expect($unit->fresh()->trashed())->toBeFalse();
    expect($item->fresh()->trashed())->toBeFalse();
    expect($category->fresh()->trashed())->toBeFalse();
});

test('location delete retains outside histories and quarantines only its subtree and current equipment', function () {
    $parent = Location::factory()->create();
    $child = Location::factory()->create(['parent_id' => $parent->id]);
    $outside = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $child, '10', $this->admin);
    app(StockManager::class)->transfer($item, $child, $outside, '2', 'Fictional transfer', null, $this->admin, (string) Str::uuid());
    $unit = Equipment::factory()->create(['location_id' => $child->id]);
    moveToDeleted($this, 'locations', [$parent->id]);
    expect($child->fresh()->removed_at)->not->toBeNull();
    expect($unit->fresh()->removed_at)->not->toBeNull();
    expect($outside->fresh()->trashed())->toBeFalse();
    expect($item->stockBalances()->where('location_id', $outside->id)->sole()->quantity)->toBe('2.0000');
    $permanent = deletedConfirmation($this, ['locations:'.$parent->id], 'permanent')->assertDontSee('>Delete permanently</button>', false);
    $this->post(route('deleted-records.store'), ['token' => $permanent->viewData('token'), 'erase_history' => '1'])->assertSessionHasErrors('operation');
    $this->assertDatabaseCount('stock_transfers', 1);
});

test('assigned equipment cannot be returned while deleted and recovers its original custody', function () {
    $unit = Equipment::factory()->create();
    $assignment = app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, $this->admin, (string) Str::uuid());
    moveToDeleted($this, 'equipment', [$unit->id]);
    expect(fn () => app(EquipmentAssignmentManager::class)->returnEquipment($unit, $assignment, $this->admin, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->get(route('equipment.show', $unit))->assertSee('Deleted record')->assertSee('Fictional recipient')->assertDontSee('Return equipment');
    $restore = deletedConfirmation($this, ['equipment:'.$unit->id]);
    $this->post(route('deleted-records.store'), ['token' => $restore->viewData('token')])->assertSessionHasNoErrors();
    expect($unit->fresh()->status)->toBe('assigned');
    expect($unit->fresh()->currentAssignment->id)->toBe($assignment->id);
});

test('permanent deletion requires acknowledgement and preserves replacement counterparts', function () {
    $replacement = EquipmentReplacement::factory()->create(['user_id' => $this->admin->id]);
    $spare = $replacement->spareEquipment;
    moveToDeleted($this, 'equipment', [$replacement->faulty_equipment_id]);
    $permanent = deletedConfirmation($this, ['equipment:'.$replacement->faulty_equipment_id], 'permanent');
    $data = ['token' => $permanent->viewData('token')];
    $this->post(route('deleted-records.store'), $data)->assertSessionHasErrors('erase_history');
    $this->post(route('deleted-records.store'), [...$data, 'erase_history' => '1'])->assertSessionHasNoErrors();
    expect(Equipment::withTrashed()->find($replacement->faulty_equipment_id))->toBeNull();
    expect($spare->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->post(route('deleted-records.store'), [...$data, 'erase_history' => '1'])->assertSessionHas('status', 'Already completed. Nothing changed.');
});

test('deleted item search type filtering and pagination work across record types', function () {
    $items = Item::factory()->count(22)->create(['name' => 'Fictional archived search']);
    moveToDeleted($this, 'items', $items->modelKeys());
    $place = Location::factory()->create(['name' => 'Fictional search room']);
    moveToDeleted($this, 'locations', [$place->id]);
    $this->get(route('deleted-records.index', ['q' => 'search', 'kind' => 'items']))->assertOk()->assertSee('Next')->assertDontSee('Fictional search room');
    $this->get(route('deleted-records.index', ['kind' => 'locations']))->assertSee('Fictional search room')->assertDontSee('Fictional archived search');
    $this->get(route('deleted-records.index', ['q' => 'missing']))->assertSee('No results found');
});

test('stale recover and old delete replays never hide a newly restored record', function () {
    $item = Item::factory()->create();
    $delete = $this->post(route('record-batches.preview'), ['kind' => 'items', 'ids' => [$item->id], 'action' => 'delete'])->assertOk();
    $data = ['token' => $delete->viewData('token')];
    $this->post(route('record-batches.store'), $data)->assertSessionHasNoErrors();
    $restore = deletedConfirmation($this, ['items:'.$item->id]);
    $this->post(route('deleted-records.store'), ['token' => $restore->viewData('token')])->assertSessionHasNoErrors();
    $this->post(route('record-batches.store'), $data)->assertSessionHas('status', 'Already completed. Nothing changed.');
    expect($item->fresh()->trashed())->toBeFalse();
});

test('viewer permissions and unconfirmed permanent requests protect deleted records', function () {
    $item = Item::factory()->create();
    moveToDeleted($this, 'items', [$item->id]);
    $confirmation = deletedConfirmation($this, ['items:'.$item->id], 'permanent');
    $this->actingAs(User::factory()->create());
    $this->get(route('deleted-records.index'))->assertForbidden();
    $this->post(route('deleted-records.preview'), ['records' => ['items:'.$item->id], 'action' => 'recover'])->assertForbidden();
    $this->post(route('deleted-records.store'), ['token' => $confirmation->viewData('token')])->assertForbidden();
    expect($item->fresh())->not->toBeNull();
});

test('changed restoration scopes and mid-restore failures preserve all removed states', function () {
    $items = Item::factory()->count(2)->create();
    moveToDeleted($this, 'items', $items->modelKeys());
    $selection = $items->map(fn ($item) => 'items:'.$item->id)->all();
    $review = deletedConfirmation($this, $selection);
    $items->first()->update(['name' => 'Changed fictional identity']);
    $this->post(route('deleted-records.store'), ['token' => $review->viewData('token')])->assertSessionHasErrors('operation');
    $review = deletedConfirmation($this, $selection);
    $operations = app(RecordBatchManager::class);
    $scope = $operations->open($this->admin, $review->viewData('token'));
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'items')) {
            throw new RuntimeException('Simulated recovery failure');
        }
    });
    expect(fn () => app(DeletedRecordManager::class)->confirm($this->admin, $scope, $operations))->toThrow(RuntimeException::class);
    expect(Item::withTrashed()->whereNotNull('removed_at')->count())->toBe(2);
    $this->assertDatabaseCount('record_operations', 1);
});

test('rolling back recoverable deletion cannot discard removed record state', function () {
    $item = Item::factory()->create();
    moveToDeleted($this, 'items', [$item->id]);
    $migration = require database_path('migrations/2026_12_01_013656_add_recoverable_deletion_to_inventory_records.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Restore or permanently delete');
    expect($item->fresh()->removed_at)->not->toBeNull();
    expect(Schema::hasColumn('items', 'removed_at'))->toBeTrue();
});
