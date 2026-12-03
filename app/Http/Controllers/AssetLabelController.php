<?php

namespace App\Http\Controllers;

use App\AssetLabelQr;
use App\Models\Equipment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AssetLabelController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:equipment,id']]);

        return view('equipment.labels', ['qr' => app(AssetLabelQr::class), 'units' => Equipment::withTrashed()->with('item')->whereIn('id', $data['ids'])->orderBy('asset_tag')->get()]);
    }

    public function show(Equipment $equipment): View
    {
        return view('equipment.labels', ['qr' => app(AssetLabelQr::class), 'units' => collect([$equipment->load('item')])]);
    }
}
