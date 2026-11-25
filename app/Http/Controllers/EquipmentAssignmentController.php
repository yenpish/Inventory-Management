<?php

namespace App\Http\Controllers;

use App\EquipmentAssignmentManager;
use App\Http\Requests\AssignEquipmentRequest;
use App\Http\Requests\ReturnEquipmentRequest;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class EquipmentAssignmentController extends Controller
{
    public function show(Equipment $equipment): View
    {
        $equipment->load(['item', 'location', 'currentAssignment']);

        return view('equipment.show', ['unit' => $equipment, 'history' => $equipment->assignments()->with(['assignedBy', 'returnedBy'])->latest('id')->paginate(15)->withQueryString(), 'events' => $equipment->events()->with(['user', 'fromLocation', 'toLocation'])->latest('id')->paginate(15, ['*'], 'activity_page')->withQueryString(), 'submissionKey' => (string) Str::uuid()]);
    }

    public function store(AssignEquipmentRequest $request, Equipment $equipment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $assignment = $manager->assign($equipment, $request->validated('recipient_name'), $request->validated('recipient_department'), $request->user(), $request->validated('submission_key'));

        return to_route('equipment.show', $equipment)->with('status', $assignment->submissionReplayed ? 'Already recorded. No equipment changed.' : $equipment->asset_tag.' assigned.');
    }

    public function update(ReturnEquipmentRequest $request, Equipment $equipment, EquipmentAssignment $assignment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $result = $manager->returnEquipment($equipment, $assignment, $request->user(), $request->validated('submission_key'));

        return to_route('equipment.show', $equipment)->with('status', $result->submissionReplayed ? 'Already recorded. No equipment changed.' : $equipment->asset_tag.' returned.');
    }
}
