<?php

namespace App\Http\Controllers;

use App\EquipmentAssignmentManager;
use App\Http\Requests\AssignEquipmentRequest;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EquipmentAssignmentController extends Controller
{
    public function show(Equipment $equipment): View
    {
        $equipment->load(['item', 'location', 'currentAssignment']);

        return view('equipment.show', ['unit' => $equipment, 'history' => $equipment->assignments()->with(['assignedBy', 'returnedBy'])->latest('id')->paginate(15)]);
    }

    public function store(AssignEquipmentRequest $request, Equipment $equipment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $manager->assign($equipment, $request->validated('recipient_name'), $request->validated('recipient_department'), $request->user());

        return to_route('equipment.show', $equipment)->with('status', $equipment->asset_tag.' assigned.');
    }

    public function update(Request $request, Equipment $equipment, EquipmentAssignment $assignment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $manager->returnEquipment($equipment, $assignment, $request->user());

        return to_route('equipment.show', $equipment)->with('status', $equipment->asset_tag.' returned.');
    }
}
