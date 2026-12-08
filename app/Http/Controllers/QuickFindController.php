<?php

namespace App\Http\Controllers;

use App\Http\Requests\QuickFindRequest;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class QuickFindController extends Controller
{
    public function index(QuickFindRequest $request): View
    {
        $search = trim($request->validated('q') ?? '');
        $groups = [];
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $equipment = Equipment::withTrashed()->whereNull('equipment.removed_at')
                ->whereHas('item', fn (Builder $query) => $query->whereNull('items.removed_at'))
                ->whereHas('location', fn (Builder $query) => $query->whereNull('locations.removed_at'))
                ->with(['item:id,name', 'location:id,name'])
                ->where(function (Builder $query) use ($pattern): void {
                    $this->matching($query, ['asset_tag', 'serial_number', 'brand', 'model'], $pattern)
                        ->orWhereHas('item', fn (Builder $query) => $this->matching($query, ['code', 'name'], $pattern));
                })
                ->orderByRaw('CASE WHEN asset_tag = ? OR serial_number = ? THEN 0 ELSE 1 END', [$search, $search])
                ->orderBy('asset_tag')->orderBy('id')->limit(11)
                ->get(['id', 'item_id', 'location_id', 'asset_tag', 'serial_number', 'brand', 'model', 'status', 'deleted_at']);
            $items = $this->matching(Item::withTrashed()->whereNull('items.removed_at'), ['code', 'name'], $pattern)
                ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [$search])
                ->orderBy('code')->orderBy('id')->limit(11)
                ->get(['id', 'code', 'name', 'tracking_type', 'is_active', 'deleted_at']);
            $locations = $this->matching(Location::withTrashed()->whereNull('locations.removed_at'), ['code', 'name'], $pattern)
                ->with('parent:id,code,name')->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [$search])
                ->orderBy('code')->orderBy('id')->limit(11)
                ->get(['id', 'parent_id', 'code', 'name', 'is_active', 'deleted_at']);
            $groups = ['Equipment' => $equipment, 'Items' => $items, 'Locations' => $locations];
        }

        return view('inventory.find', ['search' => $search, 'groups' => $groups]);
    }

    /** @param list<string> $columns */
    private function matching(Builder $query, array $columns, string $pattern): Builder
    {
        return $query->where(function (Builder $query) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $query->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}
