<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryFilterRequest;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Contracts\View\View;

class OperationalDetailController extends Controller
{
    public function item(Item $item): View
    {
        $item->load('category');

        return view('inventory.item-detail', ['item' => $item, 'balances' => StockBalance::withCountStatus()->with(['item', 'location'])->where('item_id', $item->id)->orderBy('location_id')->paginate(20)->withQueryString(), 'movements' => StockMovement::with(['item', 'location', 'user', 'outgoingTransfer.fromLocation', 'outgoingTransfer.toLocation', 'incomingTransfer.fromLocation', 'incomingTransfer.toLocation'])->where('item_id', $item->id)->latest('id')->paginate(10, ['*'], 'movements_page')->withQueryString(), 'equipment' => Equipment::with(['item', 'location', 'currentAssignment'])->where('item_id', $item->id)->orderBy('asset_tag')->paginate(15, ['*'], 'equipment_page')->withQueryString()]);
    }

    public function location(InventoryFilterRequest $request, Location $location): View
    {
        $location->load('parent');

        return view('inventory.location-detail', ['location' => $location, 'children' => $location->children()->orderBy('name')->get(), 'balances' => StockBalance::withCountStatus()->with(['item', 'location'])->where('location_id', $location->id)->orderBy('item_id')->paginate(15)->withQueryString(), 'equipment' => Equipment::with(['item', 'location', 'currentAssignment'])->where('location_id', $location->id)->when($request->validated('equipment_status'), fn ($query, $status) => $query->where('status', $status))->orderBy('asset_tag')->paginate(15, ['*'], 'equipment_page')->withQueryString()]);
    }
}
