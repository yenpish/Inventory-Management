<?php

namespace App\Http\Controllers;

use App\EquipmentAssignmentManager;
use App\Http\Requests\AssignEquipmentRequest;
use App\Http\Requests\ReturnEquipmentRequest;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentReplacement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EquipmentAssignmentController extends Controller
{
    public function show(Equipment $equipment): View
    {
        $equipment->load(['item', 'location', 'currentAssignment']);

        $events = DB::table('equipment_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('locations as f', 'f.id', '=', 'e.from_location_id')->leftJoin('locations as t', 't.id', '=', 'e.to_location_id')->where('e.equipment_id', $equipment->id)->selectRaw('e.id as record_id, e.occurred_at, e.action as kind, e.reason as detail, u.name as actor, f.name as from_location, t.name as to_location, NULL as department, f.code as from_code, t.code as to_code');
        $assigned = DB::table('equipment_assignments as a')->leftJoin('users as u', 'u.id', '=', 'a.assigned_by')->where('a.equipment_id', $equipment->id)->selectRaw("a.id as record_id, a.assigned_at as occurred_at, 'Assigned' as kind, a.recipient_name as detail, u.name as actor, NULL as from_location, NULL as to_location, a.recipient_department as department, NULL as from_code, NULL as to_code");
        $returned = DB::table('equipment_assignments as a')->leftJoin('users as u', 'u.id', '=', 'a.returned_by')->where('a.equipment_id', $equipment->id)->whereNotNull('a.returned_at')->selectRaw("a.id as record_id, a.returned_at as occurred_at, 'Returned' as kind, a.recipient_name as detail, u.name as actor, NULL as from_location, NULL as to_location, a.recipient_department as department, NULL as from_code, NULL as to_code");
        $timeline = DB::query()->fromSub($events->unionAll($assigned)->unionAll($returned), 'activity')->orderByDesc('occurred_at')->orderByDesc('record_id')->orderByRaw("CASE WHEN kind = 'Returned' THEN 2 WHEN kind = 'registered' THEN 0 ELSE 1 END DESC")->orderBy('kind')->paginate(15)->withQueryString();

        return view('equipment.show', ['unit' => $equipment, 'timeline' => $timeline, 'replacements' => EquipmentReplacement::where('faulty_equipment_id', $equipment->id)->orWhere('spare_equipment_id', $equipment->id)->latest('id')->limit(5)->get(), 'submissionKey' => (string) Str::uuid()]);
    }

    public function store(AssignEquipmentRequest $request, Equipment $equipment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $assignment = $manager->assign($equipment, $request->validated('recipient_name'), $request->validated('recipient_department'), $request->user(), $request->validated('submission_key'));

        return to_route('equipment.show', $equipment)->with('status', $assignment->submissionReplayed ? 'Already recorded. No equipment changed.' : $equipment->asset_tag.' assigned.');
    }

    public function create(Equipment $equipment, EquipmentAssignment $assignment): View|RedirectResponse
    {
        abort_unless($assignment->equipment_id === $equipment->id, 404);
        if ($assignment->returned_at !== null || $assignment->active_equipment_id !== $equipment->id || $equipment->status !== 'assigned') {
            return to_route('equipment.show', $equipment)->withErrors(['equipment' => 'This assignment is no longer active.']);
        }
        $equipment->load(['item', 'location']);

        return view('equipment.return', ['unit' => $equipment, 'assignment' => $assignment, 'submissionKey' => (string) Str::uuid()]);
    }

    public function update(ReturnEquipmentRequest $request, Equipment $equipment, EquipmentAssignment $assignment, EquipmentAssignmentManager $manager): RedirectResponse
    {
        $result = $manager->returnEquipment($equipment, $assignment, $request->user(), $request->validated('submission_key'));

        return to_route('equipment.show', $equipment)->with('status', $result->submissionReplayed ? 'Already recorded. No equipment changed.' : $equipment->asset_tag.' returned.');
    }
}
