<?php

namespace App\Http\Controllers;

use App\EquipmentLifecycleManager;
use App\Http\Requests\EquipmentActionRequest;
use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\Location;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class EquipmentActionController extends Controller
{
    public const array Labels = ['transfer' => 'Transfer', 'repair' => 'Send for repair', 'complete-repair' => 'Complete repair', 'retire' => 'Retire', 'dispose' => 'Record disposal'];

    public function create(Equipment $equipment, string $action): View
    {
        abort_unless(in_array($action, $equipment->availableActions(), true), 404);
        $equipment->load(['item', 'location', 'currentAssignment']);

        return view('equipment.action', ['unit' => $equipment, 'action' => $action, 'label' => self::Labels[$action], 'locations' => Location::where('is_active', true)->orderBy('name')->get(), 'submissionKey' => (string) Str::uuid()]);
    }

    public function store(EquipmentActionRequest $request, Equipment $equipment, string $action, EquipmentLifecycleManager $manager): RedirectResponse
    {
        $data = $request->validated();
        $event = $manager->record($equipment, $action, empty($data['location_id']) ? null : Location::withTrashed()->findOrFail($data['location_id']), $data['reason'], $request->user(), $data['submission_key']);

        return to_route('equipment.show', $equipment)->with('status', $event->submissionReplayed ? 'Already recorded. No equipment changed.' : EquipmentEvent::Labels[$action].': '.$equipment->asset_tag.'.');
    }
}
