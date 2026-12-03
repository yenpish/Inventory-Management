<?php

namespace App\Http\Controllers;

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Http\Requests\EquipmentActionRequest;
use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\Location;
use App\RecordBatchManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EquipmentActionController extends Controller
{
    public const array Labels = ['return-repair' => 'Return for repair', 'transfer' => 'Transfer', 'repair' => 'Send for repair', 'complete-repair' => 'Complete repair', 'retire' => 'Retire', 'dispose' => 'Record disposal'];

    public function create(Request $request, Equipment $equipment, string $action, RecordBatchManager $operations): View
    {
        $equipment->load(['item', 'location', 'currentAssignment']);
        abort_unless($action === 'return-repair' ? ! $equipment->trashed() && $equipment->status === 'assigned' && $equipment->currentAssignment !== null : in_array($action, $equipment->availableActions(), true), 404);

        $token = $action === 'return-repair' ? $operations->seal($request->user(), ['purpose' => 'return-repair', 'equipment_id' => $equipment->id, 'assignment_id' => $equipment->currentAssignment->id, 'equipment_snapshot' => hash('sha256', json_encode($equipment->getAttributes(), JSON_THROW_ON_ERROR)), 'assignment_snapshot' => hash('sha256', json_encode($equipment->currentAssignment->getAttributes(), JSON_THROW_ON_ERROR))]) : null;

        return view('equipment.action', ['token' => $token, 'unit' => $equipment, 'action' => $action, 'label' => self::Labels[$action], 'locations' => Location::where('is_active', true)->orderBy('name')->get(), 'submissionKey' => (string) Str::uuid()]);
    }

    public function store(EquipmentActionRequest $request, Equipment $equipment, string $action, EquipmentLifecycleManager $manager, EquipmentAssignmentManager $assignments, RecordBatchManager $operations): RedirectResponse
    {
        $data = $request->validated();
        if ($action === 'return-repair') {
            $scope = $operations->open($request->user(), $data['token']);
            abort_unless(($scope['purpose'] ?? null) === 'return-repair' && $scope['equipment_id'] === $equipment->id, 422);
            $result = $assignments->returnForRepair($request->user(), $scope, empty($data['location_id']) ? null : Location::withTrashed()->findOrFail($data['location_id']), $data['reason']);

            return to_route('equipment.show', $equipment)->with('status', $result['replayed'] ? 'Already recorded. No equipment changed.' : $equipment->asset_tag.' returned for repair.');
        }
        $event = $manager->record($equipment, $action, empty($data['location_id']) ? null : Location::withTrashed()->findOrFail($data['location_id']), $data['reason'], $request->user(), $data['submission_key']);

        return to_route('equipment.show', $equipment)->with('status', $event->submissionReplayed ? 'Already recorded. No equipment changed.' : EquipmentEvent::Labels[$action].': '.$equipment->asset_tag.'.');
    }
}
