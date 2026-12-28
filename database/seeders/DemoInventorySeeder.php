<?php

namespace Database\Seeders;

use App\DemoWorkspace;
use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\EquipmentReplacementManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use App\RecordManager;
use App\StockManager;
use App\StocktakeManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoInventorySeeder extends Seeder
{
    public function run(): void
    {
        app(DemoWorkspace::class)->assertSafe();
        if (Item::withTrashed()->exists() || ItemCategory::withTrashed()->exists() || Location::withTrashed()->exists() || Equipment::withTrashed()->exists()) {
            return;
        }
        DB::transaction(function (): void {
            $actor = User::where('is_admin', true)->orderBy('id')->first() ?? User::create(['name' => 'Demo Administrator', 'email' => 'recorder@example.test', 'password' => Str::random(64)]);
            $actor->forceFill(['is_admin' => true])->save();
            $this->seedInventory($actor);
        });
    }

    protected function seedInventory(User $actor, bool $includeCleanupExamples = true): void
    {
        $supplies = ItemCategory::create(['code' => 'DEMO-SUPPLIES', 'name' => 'Office supplies', 'is_active' => true]);
        $assets = ItemCategory::create(['code' => 'DEMO-EQUIPMENT', 'name' => 'Equipment', 'is_active' => true]);
        if ($includeCleanupExamples) {
            ItemCategory::create(['code' => 'DEMO-UNUSED', 'name' => 'Accidental demo category', 'is_active' => true]);
        }
        $hq = Location::create(['code' => 'DEMO-HQ', 'name' => 'Demo Headquarters', 'is_active' => true]);
        $store = Location::create(['code' => 'DEMO-STORE', 'name' => 'Demo Store', 'parent_id' => $hq->id, 'is_active' => true]);
        $branch = Location::create(['code' => 'DEMO-BRANCH', 'name' => 'Demo Branch', 'is_active' => true]);
        $repair = Location::create(['code' => 'DEMO-REPAIR', 'name' => 'Demo Repair Room', 'parent_id' => $hq->id, 'is_active' => true]);
        Location::create(['code' => 'DEMO-EMPTY', 'name' => 'Unused demo room', 'is_active' => true]);
        $paper = Item::create(['code' => 'DEMO-PAPER', 'name' => 'A4 paper', 'item_category_id' => $supplies->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'ream', 'is_active' => true]);
        $toner = Item::create(['code' => 'DEMO-TONER', 'name' => 'Printer toner', 'item_category_id' => $supplies->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'cartridge', 'is_active' => true]);
        $cable = Item::create(['code' => 'DEMO-CABLE', 'name' => 'Network cable', 'item_category_id' => $supplies->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'metre', 'is_active' => true]);
        $laptop = Item::create(['code' => 'DEMO-LAPTOP', 'name' => 'Office laptop', 'item_category_id' => $assets->id, 'tracking_type' => 'asset', 'unit_of_measure' => 'piece', 'is_active' => true]);
        $monitor = Item::create(['code' => 'DEMO-MONITOR', 'name' => 'Office monitor', 'item_category_id' => $assets->id, 'tracking_type' => 'asset', 'unit_of_measure' => 'piece', 'is_active' => true]);
        if ($includeCleanupExamples) {
            Item::create(['code' => 'DEMO-ERROR', 'name' => 'Accidental demo item', 'item_category_id' => $supplies->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'piece', 'is_active' => true]);
        }
        $archived = Item::create(['code' => 'DEMO-ARCHIVED', 'name' => 'Archived legacy label', 'item_category_id' => $supplies->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'piece', 'is_active' => true]);
        app(RecordManager::class)->change('items', $archived->id, 'archive');
        $stock = app(StockManager::class);
        $stock->receive($paper, $store, '20', $actor, 'Opening demo receipt');
        $stock->issue($paper, $store, '3', $actor, 'Bulk department issue');
        $stock->count($paper, $store, '14', '17', '15', 'Weekly cupboard count', $actor, (string) Str::uuid());
        $stock->transfer($paper, $store, $branch, '4', 'Branch replenishment', 'DEMO-DIST-001', $actor, (string) Str::uuid());
        $stock->receive($toner, $store, '4', $actor, 'Opening demo receipt');
        $stock->count($toner, $store, '4', '4', '5', 'Opening physical check', $actor, (string) Str::uuid());
        $stock->receive($cable, $store, '50.5', $actor, 'Opening demo receipt');
        $stock->transfer($cable, $store, $branch, '12.25', 'Branch network work', 'DEMO-DIST-002', $actor, (string) Str::uuid());
        $stocktakes = app(StocktakeManager::class);
        $operations = app(RecordBatchManager::class);
        $sessionScope = $stocktakes->preview($store, [$toner->id => '4', $cable->id => '38.25'], 'Opening storeroom stocktake');
        $stocktakes->confirm($actor, $operations->open($actor, $operations->seal($actor, $sessionScope)));
        $create = fn (string $tag, Item $item, Location $location): Equipment => Equipment::create(['item_id' => $item->id, 'asset_tag' => $tag, 'brand' => 'Demo', 'model' => $item->id === $laptop->id ? 'Pro 14' : 'Display 24', 'location_id' => $location->id, 'status' => 'available']);
        $assignments = app(EquipmentAssignmentManager::class);
        $lifecycle = app(EquipmentLifecycleManager::class);
        $one = $create('DEMO-LT-001', $laptop, $store);
        $lifecycle->record($one, 'transfer', $branch, 'Branch deployment', $actor, (string) Str::uuid());
        $two = $create('DEMO-LT-002', $laptop, $store);
        $assignments->assign($one, 'Fictional Amina', 'Demo Finance', $actor, (string) Str::uuid());
        $replacements = app(EquipmentReplacementManager::class);
        $replacementScope = $replacements->preview($one->id, $two->id, $repair->id, $branch->id, 'Display flickers', 'Keep demo branch work running');
        $replacements->confirm($actor, $operations->open($actor, $operations->seal($actor, $replacementScope)));
        $assignments->returnEquipment($two, $two->fresh()->currentAssignment, $actor, (string) Str::uuid());
        $lifecycle->record($two, 'transfer', $store, 'Spare returned to storage', $actor, (string) Str::uuid());
        $lifecycle->record($one, 'complete-repair', $store, 'Display cable replaced and tested', $actor, (string) Str::uuid());
        $three = $create('DEMO-LT-003', $laptop, $branch);
        $assignments->assign($three, 'Fictional Daniel', 'Demo Operations', $actor, (string) Str::uuid());
        $four = $create('DEMO-LT-004', $laptop, $branch);
        $old = $assignments->assign($four, 'Fictional Mei', 'Demo Support', $actor, (string) Str::uuid());
        $assignments->returnEquipment($four, $old, $actor, (string) Str::uuid());
        $lifecycle->record($four, 'repair', $repair, 'Keyboard failure', $actor, (string) Str::uuid());
        $retired = $create('DEMO-MON-001', $monitor, $store);
        $lifecycle->record($retired, 'retire', null, 'Obsolete demo monitor', $actor, (string) Str::uuid());
        $disposed = $create('DEMO-MON-002', $monitor, $store);
        $lifecycle->record($disposed, 'retire', null, 'Beyond economical repair', $actor, (string) Str::uuid());
        $lifecycle->record($disposed, 'dispose', null, 'Fictional disposal outcome', $actor, (string) Str::uuid());
        if ($includeCleanupExamples) {
            $create('DEMO-TEMP', $laptop, $store);
        }
    }
}
