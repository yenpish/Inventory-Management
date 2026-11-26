<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\StocktakeEntry;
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

test('dashboard work queues count real eligible positions and equipment with matching drill downs', function () {
    $place = Location::factory()->create();
    $stock = app(StockManager::class);
    $low = Item::factory()->create(['tracking_type' => 'stock']);
    $never = Item::factory()->create(['tracking_type' => 'stock']);
    $zero = Item::factory()->create(['tracking_type' => 'stock']);
    $inactive = Item::factory()->create(['tracking_type' => 'stock']);
    $stock->count($low, $place, '1.2501', '0', '2', 'Fictional count', $this->admin, (string) Str::uuid());
    $stock->receive($never, $place, '3');
    $stock->count($zero, $place, '0', '0', '1', 'Fictional zero count', $this->admin, (string) Str::uuid());
    $stock->receive($inactive, $place, '1');
    $inactive->update(['is_active' => false]);
    $archivedPlace = Location::factory()->create();
    $stock->receive($never, $archivedPlace, '2');
    $archivedPlace->delete();
    $maintenance = Equipment::factory()->create(['status' => 'maintenance']);
    $spare = Equipment::factory()->create();
    $disabled = Equipment::factory()->create();
    $disabled->item->update(['is_active' => false]);
    $assigned = Equipment::factory()->create();
    app(EquipmentAssignmentManager::class)->assign($assigned, 'Fictional recipient', null, $this->admin);
    $archived = Equipment::factory()->create();
    $archived->delete();
    $this->get(route('dashboard'))->assertOk()->assertViewHas('queues', ['low' => 2, 'uncounted' => 1, 'maintenance' => 1, 'spares' => 1])->assertSee('1.2501')->assertSee($maintenance->asset_tag)->assertSee($spare->asset_tag)->assertDontSee($disabled->asset_tag);
    $this->get(route('balances.index', ['balance' => 'low', 'operational' => 1]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->count() === 2);
    $this->get(route('balances.index', ['count_status' => 'never', 'operational' => 1]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->count() === 1 && $rows->first()->item_id === $never->id && $rows->first()->location_id === $place->id);
    $this->get(route('equipment.index', ['status' => 'available', 'operational' => 1]))->assertOk()->assertViewHas('equipment', fn ($rows) => $rows->modelKeys() === [$spare->id]);
});

test('dashboard links completed sessions and replacements without fabricated statistics', function () {
    $entry = StocktakeEntry::factory()->create();
    $replacement = EquipmentReplacement::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee('href="'.route('stocktakes.show', $entry->stocktake).'"', false)->assertSee('href="'.route('replacements.show', $replacement).'"', false)->assertSee($replacement->faultyEquipment->asset_tag)->assertSee($replacement->spareEquipment->asset_tag)->assertDontSee('Start stocktake');
});

test('empty operational dashboard reports zero queues and honest empty states', function () {
    $this->get(route('dashboard'))->assertOk()->assertViewHas('queues', ['low' => 0, 'uncounted' => 0, 'maintenance' => 0, 'spares' => 0])->assertSee('No completed stocktakes.')->assertSee('No completed replacements.')->assertSee('No stock transactions yet');
});
