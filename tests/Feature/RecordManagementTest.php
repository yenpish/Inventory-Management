<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordManager;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});
test('unused accidental records can be deleted only after explicit confirmation', function (string $kind, string $class) {
    $record = $class::factory()->create();
    $other = $class::factory()->create();
    $confirmation = $this->get(route('records.show', [$kind, $record->id]))->assertOk()->assertSee('>Delete</button>', false);
    $this->post(route('records.update', [$kind, $record->id]), ['action' => 'delete'])->assertSessionHasErrors('token');
    $this->post(route('records.update', [$kind, $record->id]), ['action' => 'delete', 'token' => $confirmation->viewData('token')])->assertSessionHasNoErrors();
    expect($class::withTrashed()->find($record->id)->removed_at)->not->toBeNull()->and($other->fresh())->not->toBeNull();
})->with([['categories', ItemCategory::class], ['items', Item::class], ['locations', Location::class], ['equipment', Equipment::class]]);
test('zero stock can be archived and restored without losing history or bypassing delete confirmation', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    app(StockManager::class)->receive($item, $location, '3');
    $url = route('records.update', ['items', $item->id]);
    $this->get(route('records.show', ['items', $item->id]))->assertOk()->assertSee('>Delete</button>', false)->assertDontSee('>Archive record<', false);
    $this->post($url, ['action' => 'delete', 'confirmation' => 'DELETE'])->assertSessionHasErrors('token');
    $this->post($url, ['action' => 'archive'])->assertSessionHasErrors('record');
    app(StockManager::class)->count($item, $location, '0', '3', null, 'Mistaken demo classification corrected to zero', $this->admin, (string) Str::uuid());
    $this->post($url, ['action' => 'archive'])->assertSessionHasNoErrors();
    expect($item->fresh()->trashed())->toBeTrue();
    $this->get(route('items.index'))->assertDontSee($item->code);
    $this->get(route('items.index', ['status' => 'archived']))->assertSee($item->code);
    expect($item->stockMovements()->first()->item->trashed())->toBeTrue();
    $this->post($url, ['action' => 'restore'])->assertSessionHasNoErrors();
    expect($item->fresh()->trashed())->toBeFalse();
    $this->assertDatabaseCount('stock_movements', 2);
});
test('used equipment preserves custody history and assigned units cannot be archived', function () {
    $unit = Equipment::factory()->create();
    $manager = app(EquipmentAssignmentManager::class);
    $assignment = $manager->assign($unit, 'Fictional person', null, $this->admin);
    $url = route('records.update', ['equipment', $unit->id]);
    $this->post($url, ['action' => 'archive'])->assertSessionHasErrors('record');
    $manager->returnEquipment($unit, $assignment, $this->admin);
    $this->post($url, ['action' => 'archive'])->assertSessionHasNoErrors();
    $this->get(route('equipment.index', ['records' => 'archived']))->assertOk()->assertSee($unit->asset_tag);
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Fictional person')->assertSee('Archived record')->assertDontSee('Assign equipment');
    $this->post($url, ['action' => 'delete', 'confirmation' => 'DELETE'])->assertSessionHasErrors('token');
    $this->post($url, ['action' => 'restore'])->assertSessionHasNoErrors();
    expect($unit->fresh()->status)->toBe('available');
    $this->assertDatabaseCount('equipment_assignments', 1);
});
test('referenced categories and locations retain history and restoration respects archived parents', function () {
    $category = ItemCategory::factory()->create();
    $item = Item::factory()->create(['item_category_id' => $category->id]);
    $manager = app(RecordManager::class);
    $manager->change('items', $item->id, 'archive');
    $manager->change('categories', $category->id, 'archive');
    $this->post(route('records.update', ['items', $item->id]), ['action' => 'restore'])->assertSessionHasErrors('record');
    $manager->change('categories', $category->id, 'restore');
    $manager->change('items', $item->id, 'restore');
    $parent = Location::factory()->create();
    $child = Location::factory()->create(['parent_id' => $parent->id]);
    $this->post(route('records.update', ['locations', $parent->id]), ['action' => 'archive'])->assertSessionHasErrors('record');
    $manager->change('locations', $child->id, 'archive');
    $manager->change('locations', $parent->id, 'archive');
    $this->post(route('records.update', ['locations', $child->id]), ['action' => 'restore'])->assertSessionHasErrors('record');
    $manager->change('locations', $parent->id, 'restore');
    $manager->change('locations', $child->id, 'restore');
    expect($child->fresh()->parent->id)->toBe($parent->id);
});
test('cleanup is admin only and cannot target operational tables directly', function () {
    $item = Item::factory()->create();
    $this->actingAs(User::factory()->create());
    $this->get(route('records.show', ['items', $item->id]))->assertForbidden();
    foreach (['delete', 'archive', 'restore'] as $action) {
        $this->post(route('records.update', ['items', $item->id]), ['action' => $action, 'confirmation' => 'DELETE'])->assertForbidden();
    }
    $this->post('/records/stock_movements/1', ['action' => 'delete', 'confirmation' => 'DELETE'])->assertNotFound();
});
