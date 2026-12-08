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
        $search = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $request->validated('q') ?? ''));
        $groups = [];
        if ($search !== '') {
            $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $pattern = '%'.$literal.'%';
            $identifier = str_replace(' ', '', $literal);
            $equipment = Equipment::withTrashed()->whereNull('equipment.removed_at')
                ->whereHas('item', fn (Builder $query) => $query->whereNull('items.removed_at'))
                ->whereHas('location', fn (Builder $query) => $query->whereNull('locations.removed_at'))
                ->with(['item:id,name', 'location:id,name'])
                ->where(function (Builder $query) use ($pattern, $identifier): void {
                    $this->matching($query, ['asset_tag', 'serial_number', 'brand', 'model'], $pattern, $identifier)
                        ->orWhereHas('item', fn (Builder $query) => $this->matching($query, ['code', 'name'], $pattern, $identifier));
                })
                ->orderByRaw('CASE WHEN '.$this->identifierColumn('asset_tag')." LIKE ? ESCAPE '!' OR ".$this->identifierColumn('serial_number')." LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$identifier, $identifier])
                ->orderBy('asset_tag')->orderBy('id')->limit(11)
                ->get(['id', 'item_id', 'location_id', 'asset_tag', 'serial_number', 'brand', 'model', 'status', 'deleted_at']);
            $items = $this->matching(Item::withTrashed()->whereNull('items.removed_at'), ['code', 'name'], $pattern, $identifier)
                ->orderByRaw('CASE WHEN '.$this->identifierColumn('code')." LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$identifier])
                ->orderBy('code')->orderBy('id')->limit(11)
                ->get(['id', 'code', 'name', 'tracking_type', 'is_active', 'deleted_at']);
            $locations = $this->matching(Location::withTrashed()->whereNull('locations.removed_at'), ['code', 'name'], $pattern, $identifier)
                ->with('parent:id,code,name')->orderByRaw('CASE WHEN '.$this->identifierColumn('code')." LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$identifier])
                ->orderBy('code')->orderBy('id')->limit(11)
                ->get(['id', 'parent_id', 'code', 'name', 'is_active', 'deleted_at']);
            $groups = ['Equipment' => $equipment, 'Items' => $items, 'Locations' => $locations];
        }

        return view('inventory.find', ['search' => $search, 'groups' => $groups]);
    }

    /** @param list<string> $columns */
    private function matching(Builder $query, array $columns, string $pattern, string $identifier): Builder
    {
        return $query->where(function (Builder $query) use ($columns, $pattern, $identifier): void {
            foreach ($columns as $column) {
                $query->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
                if (in_array($column, ['asset_tag', 'serial_number', 'code'], true)) {
                    $query->orWhereRaw($this->identifierColumn($column)." LIKE ? ESCAPE '!'", [$identifier]);
                }
            }
        });
    }

    /** Ignore ASCII whitespace only for exact identifier fallbacks, never for ordinary text. */
    private function identifierColumn(string $column): string
    {
        foreach ([9, 10, 11, 12, 13, 32] as $character) {
            $column = 'REPLACE('.$column.', CHAR('.$character."), '')";
        }

        return $column;
    }
}
