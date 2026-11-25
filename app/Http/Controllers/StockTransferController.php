<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockTransferRequest;
use App\Models\Item;
use App\Models\Location;
use App\StockManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class StockTransferController extends Controller
{
    public function create(): View
    {
        return view('inventory.transfer-form', ['items' => Item::where('tracking_type', 'stock')->where('is_active', true)->orderBy('name')->get(), 'locations' => Location::where('is_active', true)->orderBy('name')->get(), 'submissionKey' => (string) Str::uuid()]);
    }

    public function store(StockTransferRequest $request, StockManager $manager): RedirectResponse
    {
        $data = $request->validated();
        $transfer = $manager->transfer(Item::withTrashed()->findOrFail($data['item_id']), Location::withTrashed()->findOrFail($data['from_location_id']), Location::withTrashed()->findOrFail($data['to_location_id']), $data['quantity'], $data['reason'], $data['reference'] ?? null, $request->user(), $data['submission_key']);

        return to_route('movements.index', ['item' => $transfer->item_id])->with('status', $transfer->wasRecentlyCreated ? 'Stock transfer #'.$transfer->id.' recorded.' : 'Already recorded. No stock changed.');
    }
}
