<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryFilterRequest;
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
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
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
            'recentMovements' => StockMovement::with(['item', 'location', 'user', 'outgoingTransfer.fromLocation', 'outgoingTransfer.toLocation', 'incomingTransfer.fromLocation', 'incomingTransfer.toLocation'])->latest('id')->limit(5)->get(),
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
        $query = StockMovement::with(['item', 'location', 'user', 'outgoingTransfer.fromLocation', 'outgoingTransfer.toLocation', 'incomingTransfer.fromLocation', 'incomingTransfer.toLocation']);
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

    public function exportBalances(InventoryFilterRequest $request): StreamedResponse
    {
        return $this->csvDownload(
            'current-stock',
            ['Item code', 'Item name', 'Item status', 'Unit of measure', 'Location code', 'Location name', 'Location status', 'Recorded quantity', 'Minimum quantity', 'Quantity to minimum', 'Last physical count (MYT)'],
            $this->balanceQuery($request)->orderBy('item_id')->orderBy('location_id'),
            fn (StockBalance $balance): array => [
                $this->spreadsheetText($balance->item->code), $this->spreadsheetText($balance->item->name), $this->recordState($balance->item),
                $this->spreadsheetText($balance->item->unit_of_measure), $this->spreadsheetText($balance->location->code), $this->spreadsheetText($balance->location->name), $this->recordState($balance->location),
                $balance->quantity, $balance->minimum_quantity, $balance->minimum_quantity === null ? null : $balance->shortage(),
                $balance->last_count_at ? CarbonImmutable::parse($balance->last_count_at, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i:s') : null,
            ],
        );
    }

    public function exportMovements(InventoryFilterRequest $request): StreamedResponse
    {
        return $this->csvDownload(
            'stock-history',
            ['Movement ID', 'Date and time (MYT)', 'Item code', 'Item name', 'Item status', 'Unit of measure', 'Location code', 'Location name', 'Location status', 'Transaction', 'Quantity change', 'Quantity before', 'Quantity after', 'Reference', 'Reason', 'Handled by', 'Transfer ID', 'From location code', 'From location name', 'To location code', 'To location name'],
            $this->movementQuery($request)->latest('id'),
            function (StockMovement $movement): array {
                $transfer = $movement->outgoingTransfer ?? $movement->incomingTransfer;

                return [
                    $movement->id, $movement->occurred_at->timezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i:s'),
                    $this->spreadsheetText($movement->item->code), $this->spreadsheetText($movement->item->name), $this->recordState($movement->item), $this->spreadsheetText($movement->item->unit_of_measure),
                    $this->spreadsheetText($movement->location->code), $this->spreadsheetText($movement->location->name), $this->recordState($movement->location),
                    $transfer ? ($movement->type === 'issue' ? 'Transfer out' : 'Transfer in') : match ($movement->type) {
                        'receipt' => 'Received', 'issue' => 'Issued', default => 'Adjusted'
                    },
                    $movement->quantity_change, $movement->quantity_before, $movement->quantity_after,
                    $this->spreadsheetText($movement->reference), $this->spreadsheetText($movement->reason), $this->spreadsheetText($movement->user?->name), $transfer?->id,
                    $this->spreadsheetText($transfer?->fromLocation->code), $this->spreadsheetText($transfer?->fromLocation->name),
                    $this->spreadsheetText($transfer?->toLocation->code), $this->spreadsheetText($transfer?->toLocation->name),
                ];
            },
        );
    }

    /**
     * @param  list<string>  $headings
     * @param  Closure(StockBalance|StockMovement): list<string|int|null>  $row
     */
    private function csvDownload(string $name, array $headings, Builder $query, Closure $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $query, $row): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Unable to open CSV output.');
            }
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $headings, ',', '"', '', "\r\n");
                foreach ($query->lazy(500) as $record) {
                    fputcsv($output, $row($record), ',', '"', '', "\r\n");
                }
            } finally {
                fclose($output);
            }
        }, $name.'-'.now()->utc()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function spreadsheetText(?string $value): string
    {
        $value ??= '';

        return preg_match('/\A[\p{Z}\p{Cf}\x00-\x20]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}\t\r\n]/u', $value) === 1 ? "\t".$value : $value;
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
