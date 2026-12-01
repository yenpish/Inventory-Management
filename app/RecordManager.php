<?php

namespace App;

use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordManager
{
    public function find(string $kind, int $id, bool $lock = false): Model
    {
        $class = match ($kind) {
            'categories' => ItemCategory::class, 'items' => Item::class, 'locations' => Location::class, 'equipment' => Equipment::class
        };

        return $class::withTrashed()->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    public function deleteReason(Model $record): ?string
    {
        $references = match (true) {
            $record instanceof ItemCategory => [['items', 'item_category_id']],
            $record instanceof Item => [['stock_balances', 'item_id'], ['stock_movements', 'item_id'], ['stock_counts', 'item_id'], ['stock_transfers', 'item_id'], ['equipment', 'item_id']],
            $record instanceof Location => [['stocktakes', 'location_id'], ['locations', 'parent_id'], ['stock_balances', 'location_id'], ['stock_movements', 'location_id'], ['stock_counts', 'location_id'], ['stock_transfers', 'from_location_id'], ['stock_transfers', 'to_location_id'], ['equipment', 'location_id'], ['equipment_events', 'from_location_id'], ['equipment_events', 'to_location_id']],
            $record instanceof Equipment => [['equipment_replacements', 'faulty_equipment_id'], ['equipment_replacements', 'spare_equipment_id'], ['equipment_assignments', 'equipment_id'], ['equipment_events', 'equipment_id']],
        };
        foreach ($references as [$table, $column]) {
            if (DB::table($table)->where($column, $record->id)->lockForUpdate()->first() !== null) {
                $dependency = match ($table) {
                    'items' => 'items in this category', 'locations' => 'sub-locations', 'equipment' => 'registered equipment', 'stock_balances' => 'recorded stock positions', 'stock_movements' => 'stock movement history', 'stock_counts' => 'physical count history', 'stock_transfers' => 'stock transfer history', 'equipment_assignments' => 'assignment history', default => 'equipment activity history'
                };

                return 'Deletion is blocked by '.$dependency.'. Archive preserves these references when the record is eligible.';
            }
        }

        return null;
    }

    public function archiveReason(Model $record): ?string
    {
        if ($record instanceof Equipment && $record->currentAssignment()->lockForUpdate()->first() !== null) {
            return 'Return this equipment before archiving it.';
        }
        if ($record instanceof Item || $record instanceof Location) {
            $column = $record instanceof Item ? 'item_id' : 'location_id';
            if (DB::table('stock_balances')->where($column, $record->id)->where('quantity', '>', 0)->lockForUpdate()->first() !== null) {
                return 'Recorded stock remains here. Reconcile or transfer it to zero before archiving.';
            }
            if (Equipment::where($column, $record->id)->whereNotIn('status', ['retired', 'disposed'])->lockForUpdate()->first() !== null) {
                return 'Active equipment still depends on this record. Move, retire or archive the equipment first.';
            }
        }
        if ($record instanceof Location && $record->children()->lockForUpdate()->first() !== null) {
            return 'Archive or reparent the sub-locations first.';
        }

        return null;
    }

    public function actions(Collection $records): array
    {
        if ($records->isEmpty()) {
            return [];
        }
        $first = $records->first();
        $references = match (true) {
            $first instanceof ItemCategory => [['items', 'item_category_id']],
            $first instanceof Item => [['stock_balances', 'item_id'], ['stock_movements', 'item_id'], ['stock_counts', 'item_id'], ['stock_transfers', 'item_id'], ['equipment', 'item_id']],
            $first instanceof Location => [['stocktakes', 'location_id'], ['locations', 'parent_id'], ['stock_balances', 'location_id'], ['stock_movements', 'location_id'], ['stock_counts', 'location_id'], ['stock_transfers', 'from_location_id'], ['stock_transfers', 'to_location_id'], ['equipment', 'location_id'], ['equipment_events', 'from_location_id'], ['equipment_events', 'to_location_id']],
            $first instanceof Equipment => [['equipment_replacements', 'faulty_equipment_id'], ['equipment_replacements', 'spare_equipment_id'], ['equipment_assignments', 'equipment_id'], ['equipment_events', 'equipment_id']],
        };
        $ids = $records->modelKeys();
        $used = [];
        foreach ($references as [$table, $column]) {
            foreach (DB::table($table)->whereIn($column, $ids)->distinct()->pluck($column) as $id) {
                $used[$id] = true;
            }
        }
        $records->load(match (true) {
            $first instanceof Equipment => ['currentAssignment', 'item', 'location'],
            $first instanceof Item => ['category'],
            $first instanceof Location => ['parent'],
            default => [],
        });
        $stock = $equipment = $children = [];
        if ($first instanceof Item || $first instanceof Location) {
            $column = $first instanceof Item ? 'item_id' : 'location_id';
            $stock = DB::table('stock_balances')->whereIn($column, $ids)->where('quantity', '>', 0)->pluck($column)->flip()->all();
            $equipment = Equipment::whereIn($column, $ids)->whereNotIn('status', ['retired', 'disposed'])->pluck($column)->flip()->all();
        }
        if ($first instanceof Location) {
            $children = Location::whereIn('parent_id', $ids)->pluck('parent_id')->flip()->all();
        }
        $details = [];
        foreach ($records as $record) {
            $archive = match (true) {
                $record instanceof Equipment && $record->currentAssignment !== null => 'Return this equipment before archiving it.',
                isset($stock[$record->id]) => 'Recorded stock remains. Reconcile or transfer it to zero first.',
                isset($equipment[$record->id]) => 'Active equipment depends on this record. Move, retire or archive it first.',
                isset($children[$record->id]) => 'Archive or reparent the sub-locations first.',
                default => null,
            };
            $details[$record->id] = ['delete' => isset($used[$record->id]) ? 'Dependent records or operational history exist. Use Archive when eligible; history is retained.' : null, 'archive' => $archive, 'restore' => $this->restoreReason($record)];
        }

        return $details;
    }

    public function restoreReason(Model $record): ?string
    {
        $parents = match (true) {
            $record instanceof Item => [$record->category],
            $record instanceof Equipment => [$record->item, $record->location],
            $record instanceof Location && $record->parent_id !== null => [$record->parent],
            default => [],
        };
        foreach ($parents as $parent) {
            if ($parent === null || $parent->trashed()) {
                return 'Restore the parent category, item or location first.';
            }
        }

        return null;
    }

    public function change(string $kind, int $id, string $action): Model
    {
        try {
            return DB::transaction(function () use ($kind, $id, $action): Model {
                $record = $this->find($kind, $id, true);
                if ($record->removed_at !== null) {
                    throw ValidationException::withMessages(['record' => 'Use Deleted Items to restore or permanently delete this record.']);
                }
                if ($action === 'delete') {
                    if (($reason = $this->deleteReason($record)) !== null) {
                        throw ValidationException::withMessages(['record' => $reason]);
                    }
                    $record->forceDelete();
                } elseif ($action === 'archive') {
                    if ($record->trashed()) {
                        return $record;
                    }
                    if (($reason = $this->archiveReason($record)) !== null) {
                        throw ValidationException::withMessages(['record' => $reason]);
                    }
                    $record->delete();
                } else {
                    if (! $record->trashed()) {
                        return $record;
                    }
                    $parents = match (true) {
                        $record instanceof Item => [$record->category()->lockForUpdate()->first()], $record instanceof Equipment => [$record->item()->lockForUpdate()->first(), $record->location()->lockForUpdate()->first()], $record instanceof Location && $record->parent_id !== null => [$record->parent()->lockForUpdate()->first()], default => []
                    };
                    foreach ($parents as $parent) {
                        if ($parent === null || $parent->trashed()) {
                            throw ValidationException::withMessages(['record' => 'Restore the parent category, item or location first.']);
                        }
                    }
                    $record->restore();
                }

                return $record;
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23000') {
                throw ValidationException::withMessages(['record' => 'Dependencies changed while saving. Reload the record and use Archive when eligible.']);
            }
            throw $exception;
        }
    }
}
