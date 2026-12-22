<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryFilterRequest;
use App\InventoryReport;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\RecordManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    public function dashboard(): View
    {
        $stock = StockBalance::operational();
        $spares = Equipment::operational()->where('status', 'available')->whereDoesntHave('currentAssignment');
        $maintenance = Equipment::where('status', 'maintenance');

        return view('inventory.dashboard', [
            'minimumPositionCount' => (clone $stock)->whereNotNull('minimum_quantity')->count(),
            'queues' => [
                'low' => (clone $stock)->whereColumn('quantity', '<', 'minimum_quantity')->count(),
                'uncounted' => (clone $stock)->uncounted()->count(),
                'maintenance' => (clone $maintenance)->count(),
                'spares' => (clone $spares)->count(),
            ],
            'lowPositions' => (clone $stock)->with(['item', 'location'])->whereColumn('quantity', '<', 'minimum_quantity')->orderBy('item_id')->orderBy('location_id')->limit(5)->get(),
            'uncountedPositions' => (clone $stock)->with(['item', 'location'])->uncounted()->orderBy('item_id')->orderBy('location_id')->limit(5)->get(),
            'maintenanceUnits' => (clone $maintenance)->with(['item', 'location'])->orderBy('asset_tag')->limit(5)->get(),
            'spareUnits' => (clone $spares)->with(['item', 'location'])->orderBy('asset_tag')->limit(5)->get(),
            'recentStocktakes' => Stocktake::with(['location', 'user'])->withCount('entries')->latest('id')->limit(5)->get(),
            'recentReplacements' => EquipmentReplacement::with(['faultyEquipment', 'spareEquipment', 'returnedAssignment'])->latest('id')->limit(5)->get(),
            'recentMovements' => StockMovement::with(['item', 'location', 'user', 'physicalCount.stocktakeEntry', 'outgoingTransfer.fromLocation', 'outgoingTransfer.toLocation', 'incomingTransfer.fromLocation', 'incomingTransfer.toLocation'])->latest('id')->limit(5)->get(),
        ]);
    }

    public function items(InventoryFilterRequest $request): View
    {
        $query = $this->applyStatus(Item::query()->whereNull('items.removed_at'), $request->validated('status') ?? 'current');
        $search = trim($request->validated('q') ?? '');
        $query->with('category')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))
            ->when($request->validated('category'), fn (Builder $query, string $id) => $query->where('item_category_id', $id))
            ->when($request->validated('tracking_type'), fn (Builder $query, string $type) => $query->where('tracking_type', $type));

        $records = $query->orderBy('code')->orderBy('id')->paginate(20)->withQueryString();

        return view('inventory.items', [
            'items' => $records,
            'recordActions' => auth()->user()->can('manage-inventory') ? app(RecordManager::class)->actions($records->getCollection()) : [],
            'categoryOptions' => ItemCategory::withTrashed()->whereNull('removed_at')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function categories(InventoryFilterRequest $request): View
    {
        $query = $this->applyStatus(ItemCategory::query()->whereNull('item_categories.removed_at'), $request->validated('status') ?? 'current');
        $search = trim($request->validated('q') ?? '');
        $query->withCount('items')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')));

        $records = $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return view('inventory.categories', [
            'categories' => $records,
            'recordActions' => auth()->user()->can('manage-inventory') ? app(RecordManager::class)->actions($records->getCollection()) : [],
        ]);
    }

    public function locations(InventoryFilterRequest $request): View
    {
        $query = $this->applyStatus(Location::query()->whereNull('locations.removed_at'), $request->validated('status') ?? 'current');
        $search = trim($request->validated('q') ?? '');
        $query->with('parent')->withCount('children')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')));

        $records = $query->orderBy('code')->orderBy('id')->paginate(20)->withQueryString();

        return view('inventory.locations', [
            'locations' => $records,
            'recordActions' => auth()->user()->can('manage-inventory') ? app(RecordManager::class)->actions($records->getCollection()) : [],
        ]);
    }

    public function balances(InventoryFilterRequest $request): View
    {
        return view('inventory.balances', [
            'minimumPositionCount' => StockBalance::operational()->whereNotNull('minimum_quantity')->count(),
            'lowPositionCount' => StockBalance::operational()->whereColumn('quantity', '<', 'minimum_quantity')->count(),
            'balances' => $this->balanceQuery($request)->orderBy('item_id')->orderBy('location_id')->paginate(20)->withQueryString(),
            'locationOptions' => Location::withTrashed()->whereNull('removed_at')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    private function balanceQuery(InventoryFilterRequest $request): Builder
    {
        $query = StockBalance::withCountStatus()->with(['item', 'location'])->whereHas('item', fn (Builder $q) => $q->whereNull('items.removed_at'))->whereHas('location', fn (Builder $q) => $q->whereNull('locations.removed_at'))
            ->when($request->validated('operational') || $request->validated('balance') === 'low', fn (Builder $query) => $query->operational())
            ->when($request->validated('count_status') === 'never', fn (Builder $query) => $query->uncounted());
        $search = trim($request->validated('q') ?? '');
        $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereHas('item', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))
            ->orWhereHas('location', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))))
            ->when($request->validated('location'), fn (Builder $query, string $id) => $query->where('location_id', $id))
            ->when($request->validated('item'), fn (Builder $query, string $id) => $query->where('item_id', $id))
            ->when($request->validated('balance') === 'positive', fn (Builder $query) => $query->where('quantity', '>', 0))
            ->when($request->validated('balance') === 'zero', fn (Builder $query) => $query->where('quantity', 0))
            ->when($request->validated('balance') === 'low', fn (Builder $query) => $query->whereColumn('quantity', '<', 'minimum_quantity'));

        return $query;
    }

    public function movements(InventoryFilterRequest $request): View
    {
        return view('inventory.movements', [
            'movements' => $this->movementQuery($request)->latest('id')->paginate(20)->withQueryString(),
            'locationOptions' => Location::withTrashed()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    private function movementQuery(InventoryFilterRequest $request): Builder
    {
        $query = StockMovement::with(['item', 'location', 'user', 'physicalCount.stocktakeEntry', 'outgoingTransfer.fromLocation', 'outgoingTransfer.toLocation', 'incomingTransfer.fromLocation', 'incomingTransfer.toLocation']);
        $search = trim($request->validated('q') ?? '');
        $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('reference', 'like', '%'.$search.'%')->orWhere('reason', 'like', '%'.$search.'%')
            ->orWhereHas('item', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))))
            ->when($request->validated('type'), function (Builder $query, string $type): void {
                if ($type === 'transfer') {
                    $query->where(fn (Builder $query) => $query->whereHas('outgoingTransfer')->orWhereHas('incomingTransfer'));
                } else {
                    $query->where('type', $type)->whereDoesntHave('outgoingTransfer')->whereDoesntHave('incomingTransfer');
                }
            })
            ->when($request->validated('location'), fn (Builder $query, string $id) => $query->where('location_id', $id))
            ->when($request->validated('item'), fn (Builder $query, string $id) => $query->where('item_id', $id))
            ->when($request->validated('from'), fn (Builder $query, string $date) => $query->where(
                'occurred_at', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Kuala_Lumpur')->utc(),
            ))
            ->when($request->validated('to'), fn (Builder $query, string $date) => $query->where(
                'occurred_at', '<', CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Kuala_Lumpur')->addDay()->utc(),
            ));

        return $query;
    }

    public function exportBalances(InventoryFilterRequest $request, InventoryReport $reports): StreamedResponse
    {
        return $reports->download(
            'current-stock',
            ['Item code' => 20, 'Item name' => 36, 'Item status' => 14, 'Unit of measure' => 18, 'Location code' => 20, 'Location name' => 36, 'Location status' => 16, 'Recorded quantity' => 24, 'Minimum quantity' => 24, 'Quantity to minimum' => 24, 'Last physical count (MYT)' => 27],
            $this->balanceQuery($request)->orderBy('item_id')->orderBy('location_id'),
            fn (StockBalance $balance): array => [
                $balance->item->code, $balance->item->name, $this->recordState($balance->item),
                $balance->item->unit_of_measure, $balance->location->code, $balance->location->name, $this->recordState($balance->location),
                $balance->quantity, $balance->minimum_quantity, $balance->minimum_quantity === null ? null : $balance->shortage(),
                $balance->last_count_at ? CarbonImmutable::parse($balance->last_count_at, 'UTC')->timezone('Asia/Kuala_Lumpur') : null,
            ],
            $request->validated('format') ?? 'csv',
        );
    }

    public function exportMovements(InventoryFilterRequest $request, InventoryReport $reports): StreamedResponse
    {
        return $reports->download(
            'stock-history',
            ['Movement ID' => 16, 'Date and time (MYT)' => 27, 'Item code' => 20, 'Item name' => 36, 'Item status' => 14, 'Unit of measure' => 18, 'Location code' => 20, 'Location name' => 36, 'Location status' => 16, 'Transaction' => 18, 'Operation' => 18, 'Quantity change' => 24, 'Quantity before' => 24, 'Quantity after' => 24, 'Reference' => 26, 'Reason' => 56, 'Handled by' => 26, 'Batch ID' => 38, 'Transfer ID' => 16, 'Stocktake ID' => 16, 'From location code' => 22, 'From location name' => 36, 'To location code' => 22, 'To location name' => 36],
            $this->movementQuery($request)->latest('id'),
            function (StockMovement $movement): array {
                $transfer = $movement->outgoingTransfer ?? $movement->incomingTransfer;
                $presentation = $movement->presentation();

                return [
                    $movement->displayId(), $movement->occurred_at->timezone('Asia/Kuala_Lumpur'),
                    $movement->item->code, $movement->item->name, $this->recordState($movement->item), $movement->item->unit_of_measure,
                    $movement->location->code, $movement->location->name, $this->recordState($movement->location),
                    $presentation['transaction'], $presentation['operation'],
                    $movement->quantity_change, $movement->quantity_before, $movement->quantity_after,
                    $movement->reference, $presentation['reason'], $movement->user?->name, $presentation['batch'], $transfer ? '#'.$transfer->id : null, $presentation['stocktake'] ? '#'.$presentation['stocktake'] : null,
                    $transfer?->fromLocation->code, $transfer?->fromLocation->name,
                    $transfer?->toLocation->code, $transfer?->toLocation->name,
                ];
            },
            $request->validated('format') ?? 'csv',
        );
    }

    private function recordState(Item|Location $record): string
    {
        return $record->removed_at ? 'Deleted' : ($record->trashed() ? 'Archived' : ($record->is_active ? 'Active' : 'Inactive'));
    }

    private function applyStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'archived' => $query->onlyTrashed(),
            'all' => $query->withTrashed(),
            default => $query,
        };
    }
}
