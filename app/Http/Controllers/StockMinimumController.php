<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryFilterRequest;
use App\Http\Requests\UpdateStockMinimumRequest;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class StockMinimumController extends Controller
{
    public function edit(InventoryFilterRequest $request, RecordBatchManager $operations): View
    {
        $context = $request->validate(['return_filters' => ['nullable', 'array:q,item,location,balance,count_status,operational,page'], 'return_filters.*' => ['nullable', 'string', 'max:100']]);
        $items = Item::where('tracking_type', 'stock')->where('is_active', true)->orderBy('name')->get();
        $locations = Location::where('is_active', true)->orderBy('name')->get();
        $item = $request->filled('item') ? $items->find($request->integer('item')) : null;
        $location = $request->filled('location') ? $locations->find($request->integer('location')) : null;
        abort_if(($request->filled('item') && $item === null) || ($request->filled('location') && $location === null), 404);
        $balance = $item && $location ? StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->first() : null;
        $returnFilters = $context['return_filters'] ?? array_filter(['item' => $item?->id, 'location' => $location?->id]);
        $token = $item && $location ? $operations->seal($request->user(), ['purpose' => 'stock-minimum', 'item_id' => $item->id, 'location_id' => $location->id, 'previous_minimum' => $balance?->minimum_quantity, 'return_filters' => $returnFilters]) : null;

        return view('inventory.minimum-form', compact('items', 'locations', 'item', 'location', 'balance', 'token', 'returnFilters'));
    }

    public function update(UpdateStockMinimumRequest $request, StockManager $stock, RecordBatchManager $operations): RedirectResponse
    {
        $scope = $operations->open($request->user(), $request->validated('token'));
        abort_unless(($scope['purpose'] ?? null) === 'stock-minimum', 422);
        $scope['minimum_quantity'] = $request->validated('minimum_quantity');
        $result = $operations->execute($request->user(), $scope, function () use ($stock, $scope): int {
            $stock->setMinimum(Item::withTrashed()->findOrFail($scope['item_id']), Location::withTrashed()->findOrFail($scope['location_id']), $scope['minimum_quantity'], $scope['previous_minimum']);

            return 1;
        });

        return to_route('balances.index', $scope['return_filters'])->with('status', $result['replayed'] ? 'Already saved. No minimum changed.' : 'Minimum saved.');
    }
}
