<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Stocktake;
use App\RecordBatchManager;
use App\StocktakeManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StocktakeController extends Controller
{
    public function index(): View
    {
        return view('inventory.stocktakes', ['sessions' => Stocktake::with(['location', 'user'])->withCount('entries')->latest('id')->paginate(20)]);
    }

    public function create(Request $request): View
    {
        $data = $request->validate(['location' => ['nullable', 'integer', 'exists:locations,id'], 'item' => ['nullable', 'integer', 'exists:items,id']]);
        $location = isset($data['location']) ? Location::where('is_active', true)->findOrFail($data['location']) : null;

        $item = isset($data['item']) ? Item::where('tracking_type', 'stock')->where('is_active', true)->findOrFail($data['item']) : null;

        return view('inventory.stocktake-form', ['item' => $item, 'location' => $location, 'locations' => Location::where('is_active', true)->orderBy('name')->get(), 'balances' => $location ? StockBalance::with('item')->where('location_id', $location->id)->when($item, fn ($query) => $query->where('item_id', $item->id))->whereHas('item', fn ($query) => $query->whereNull('items.deleted_at')->where('tracking_type', 'stock')->where('is_active', true))->orderBy('item_id')->get() : collect()]);
    }

    public function preview(Request $request, StocktakeManager $stocktakes, RecordBatchManager $operations): View
    {
        $data = $request->validate(['location_id' => ['required', 'integer', 'exists:locations,id'], 'counts' => ['required', 'array', 'max:200'], 'counts.*' => ['nullable', 'string', 'max:19'], 'reason' => ['required', 'string', 'max:1000']]);
        $scope = $stocktakes->preview(Location::findOrFail($data['location_id']), $data['counts'], $data['reason']);

        return view('inventory.stocktake-review', ['scope' => $scope, 'token' => $operations->seal($request->user(), $scope)]);
    }

    public function store(Request $request, StocktakeManager $stocktakes, RecordBatchManager $operations): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string']]);
        $scope = $operations->open($request->user(), $data['token']);
        abort_unless(($scope['purpose'] ?? null) === 'stocktake', 422);
        $session = $stocktakes->confirm($request->user(), $scope);

        return $session ? to_route('stocktakes.show', $session)->with('status', 'Stocktake recorded.') : to_route('stocktakes.index')->with('status', 'Previously recorded stocktake was removed from the demo workspace.');
    }

    public function show(Stocktake $stocktake): View
    {
        $stocktake->load(['location', 'user', 'entries.item', 'entries.observation']);

        return view('inventory.stocktake-detail', ['session' => $stocktake]);
    }
}
