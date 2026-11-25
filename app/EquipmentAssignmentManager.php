<?php

namespace App;

use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EquipmentAssignmentManager
{
    public function assign(Equipment $equipment, string $recipientName, ?string $department, User $actor): EquipmentAssignment
    {
        return DB::transaction(function () use ($equipment, $recipientName, $department, $actor): EquipmentAssignment {
            $unit = Equipment::withTrashed()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            $item = $unit->item()->lockForUpdate()->first();
            $location = $unit->location()->lockForUpdate()->first();
            if ($unit->trashed() || $unit->status !== 'available' || $unit->currentAssignment()->exists()) {
                throw ValidationException::withMessages(['equipment' => 'This equipment is not available.']);
            }
            if ($item === null || $item->trashed() || ! $item->is_active || $item->tracking_type !== 'asset' || $location === null || $location->trashed() || ! $location->is_active) {
                throw ValidationException::withMessages(['equipment' => 'An active asset item and location are required.']);
            }
            $assignment = new EquipmentAssignment;
            $assignment->equipment_id = $unit->id;
            $assignment->active_equipment_id = $unit->id;
            $assignment->recipient_name = $recipientName;
            $assignment->recipient_department = $department;
            $assignment->assigned_at = now('UTC');
            $assignment->assigned_by = $actor->id;
            $assignment->save();
            $unit->status = 'assigned';
            $unit->save();

            return $assignment;
        }, attempts: 3);
    }

    public function returnEquipment(Equipment $equipment, EquipmentAssignment $assignment, User $actor): EquipmentAssignment
    {
        return DB::transaction(function () use ($equipment, $assignment, $actor): EquipmentAssignment {
            $unit = Equipment::withTrashed()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            $record = $unit->assignments()->whereKey($assignment->id)->lockForUpdate()->first();
            if ($record === null || $record->returned_at !== null || $unit->status !== 'assigned' || $record->active_equipment_id !== $unit->id) {
                throw ValidationException::withMessages(['equipment' => 'This assignment is no longer active.']);
            }
            $record->returned_at = now('UTC');
            $record->returned_by = $actor->id;
            $record->active_equipment_id = null;
            $record->save();
            $unit->status = 'available';
            $unit->save();

            return $record;
        }, attempts: 3);
    }
}
