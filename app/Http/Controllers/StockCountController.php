<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryFilterRequest;
use App\Http\Requests\StockCountRequest;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\QuantityFormatter;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StockCountController extends Controller
{
    public function create(): View
    {
        return view('inventory.count-form', [...$this->options(), 'draft' => session()->getOldInput()]);
    }

    public function preview(StockCountRequest $request, StockManager $manager, RecordBatchManager $operations): View
    {
        $data = $request->validated();
        $item = Item::withTrashed()->findOrFail($data['item_id']);
        $location = Location::withTrashed()->findOrFail($data['location_id']);
        $preview = $manager->previewCount($item, $location, $data['counted_quantity'], $data['minimum_quantity'] ?? null);

        return view('inventory.count-form', [...$this->options(), 'editToken' => $operations->seal($request->user(), ['purpose' => 'single-count-edit', 'data' => $data]), 'preview' => $preview, 'data' => $data, 'item' => $item, 'location' => $location]);
    }

    public function edit(Request $request, RecordBatchManager $operations): View
    {
        $request->validate(['edit_token' => ['required', 'string']]);
        $scope = $operations->open($request->user(), $request->input('edit_token'));
        abort_unless(($scope['purpose'] ?? null) === 'single-count-edit', 422);

        return view('inventory.count-form', [...$this->options(), 'draft' => $scope['data']]);
    }

    public function store(StockCountRequest $request, StockManager $manager): RedirectResponse
    {
        $data = $request->validated();
        $count = $manager->count(Item::withTrashed()->findOrFail($data['item_id']), Location::withTrashed()->findOrFail($data['location_id']), $data['counted_quantity'], $data['expected_quantity'], $data['minimum_quantity'] ?? null, $data['reason'], $request->user(), $data['submission_key']);

        return to_route('items.show', $count->item_id)->with('status', $count->wasRecentlyCreated ? 'Stock count recorded.' : 'Already recorded. No stock changed.');
    }

    public function index(InventoryFilterRequest $request): View
    {
        $search = trim($request->validated('q') ?? '');
        $query = StockCount::with(['item', 'location', 'user'])->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('reason', 'like', '%'.$search.'%')->orWhereHas('item', fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'))));

        return view('inventory.counts', ['counts' => $query->when($request->validated('item'), fn ($query, $id) => $query->where('item_id', $id))->when($request->validated('location'), fn ($query, $id) => $query->where('location_id', $id))->latest('id')->paginate(20)->withQueryString(), 'locationOptions' => Location::withTrashed()->orderBy('name')->pluck('name', 'id')]);
    }

    private function options(): array
    {
        $balances = StockBalance::all(['item_id', 'location_id', 'quantity', 'minimum_quantity']);

        return ['draft' => [], 'items' => Item::where('tracking_type', 'stock')->where('is_active', true)->orderBy('name')->get(), 'locations' => Location::where('is_active', true)->orderBy('name')->get(), 'availability' => $balances->mapWithKeys(fn (StockBalance $balance): array => [$balance->item_id.':'.$balance->location_id => QuantityFormatter::format($balance->quantity)])->all(), 'minimums' => $balances->mapWithKeys(fn (StockBalance $balance): array => [$balance->item_id.':'.$balance->location_id => $balance->minimum_quantity === null ? '' : QuantityFormatter::format($balance->minimum_quantity)])->all(), 'submissionKey' => (string) Str::uuid(), 'preview' => null];
    }
}
