<?php

namespace App\Http\Controllers;

use App\EquipmentReplacementManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Location;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EquipmentReplacementController extends Controller
{
    public function index(): View
    {
        return view('equipment.replacements', ['replacements' => EquipmentReplacement::with(['faultyEquipment', 'spareEquipment', 'returnedAssignment', 'user'])->latest('id')->paginate(20)]);
    }

    public function create(Equipment $equipment): View
    {
        $equipment->load(['item', 'location', 'currentAssignment']);
        abort_unless($equipment->status === 'assigned' && $equipment->currentAssignment !== null, 422, 'Only currently assigned equipment can be replaced.');

        return view('equipment.replace', ['faulty' => $equipment, 'spares' => Equipment::with('location')->where('item_id', $equipment->item_id)->where('status', 'available')->whereDoesntHave('currentAssignment')->whereHas('item', fn ($query) => $query->whereNull('items.deleted_at')->where('is_active', true))->whereHas('location', fn ($query) => $query->whereNull('locations.deleted_at')->where('is_active', true))->orderBy('asset_tag')->get(), 'locations' => Location::where('is_active', true)->orderBy('name')->get()]);
    }

    public function preview(Request $request, Equipment $equipment, EquipmentReplacementManager $replacements, RecordBatchManager $operations): View
    {
        $data = $request->validate(['spare_id' => ['required', 'integer', 'exists:equipment,id'], 'repair_location' => ['nullable', 'integer', 'exists:locations,id'], 'spare_location' => ['nullable', 'integer', 'exists:locations,id'], 'problem' => ['required', 'string', 'max:1000'], 'reason' => ['required', 'string', 'max:1000']]);
        $scope = $replacements->preview($equipment->id, $data['spare_id'], $data['repair_location'] ?? null, $data['spare_location'] ?? null, $data['problem'], $data['reason']);

        return view('equipment.replace-review', ['scope' => $scope, 'token' => $operations->seal($request->user(), $scope)]);
    }

    public function store(Request $request, EquipmentReplacementManager $replacements, RecordBatchManager $operations): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'handover_confirmed' => ['accepted']]);
        $scope = $operations->open($request->user(), $data['token']);
        abort_unless(($scope['purpose'] ?? null) === 'replacement', 422);
        $replacement = $replacements->confirm($request->user(), $scope);

        return $replacement ? to_route('replacements.show', $replacement)->with('status', 'Equipment replacement recorded.') : to_route('replacements.index')->with('status', 'Previously recorded replacement was removed from the demo workspace.');
    }

    public function show(EquipmentReplacement $replacement): View
    {
        $replacement->load(['faultyEquipment', 'spareEquipment', 'returnedAssignment', 'replacementAssignment', 'repairEvent.fromLocation', 'repairEvent.toLocation', 'spareTransferEvent.fromLocation', 'spareTransferEvent.toLocation', 'user']);

        return view('equipment.replacement-detail', ['replacement' => $replacement]);
    }
}
