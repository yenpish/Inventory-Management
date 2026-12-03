<?php

namespace App;

use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentSubmission;
use App\Models\Location;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EquipmentAssignmentManager
{
    public function __construct(private EquipmentLifecycleManager $lifecycle, private RecordBatchManager $operations) {}

    public function returnForRepair(User $actor, array $scope, ?Location $destination, string $reason): array
    {
        abort_unless(($scope['purpose'] ?? null) === 'return-repair', 422);
        $scope = [...$scope, 'destination' => $destination?->id, 'reason' => $reason];

        return $this->operations->execute($actor, $scope, function () use ($actor, $scope, $destination, $reason): int {
            $unit = Equipment::withTrashed()->whereKey($scope['equipment_id'])->lockForUpdate()->firstOrFail();
            $assignment = $unit->assignments()->whereKey($scope['assignment_id'])->lockForUpdate()->first();
            if ($unit->trashed() || $assignment === null || hash('sha256', json_encode($unit->getAttributes(), JSON_THROW_ON_ERROR)) !== $scope['equipment_snapshot'] || hash('sha256', json_encode($assignment->getAttributes(), JSON_THROW_ON_ERROR)) !== $scope['assignment_snapshot']) {
                throw ValidationException::withMessages(['equipment' => 'Equipment or assignment changed. Open Return for repair again.']);
            }
            $this->returnEquipment($unit, $assignment, $actor, (string) Str::uuid());
            $this->lifecycle->record($unit, 'repair', $destination, $reason, $actor, (string) Str::uuid());

            return 1;
        });
    }

    public function assign(Equipment $equipment, string $recipientName, ?string $department, User $actor, ?string $submissionKey = null): EquipmentAssignment
    {
        return $this->record($equipment, $actor, 'assign', $submissionKey, ['recipient_name' => $recipientName, 'recipient_department' => $department], function (Equipment $unit) use ($recipientName, $department, $actor): EquipmentAssignment {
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
        });
    }

    public function returnEquipment(Equipment $equipment, EquipmentAssignment $assignment, User $actor, ?string $submissionKey = null): EquipmentAssignment
    {
        return $this->record($equipment, $actor, 'return', $submissionKey, ['id' => $assignment->id], function (Equipment $unit) use ($assignment, $actor): EquipmentAssignment {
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
        });
    }

    /**
     * @param  array<string, int|string|null>  $details
     * @param  Closure(Equipment): EquipmentAssignment  $operation
     */
    private function record(Equipment $equipment, User $actor, string $action, ?string $key, array $details, Closure $operation): EquipmentAssignment
    {
        if ($key !== null && ! Str::isUuid($key)) {
            throw ValidationException::withMessages(['submission_key' => 'Invalid submission. Open the equipment page again.']);
        }
        $key = $key === null ? null : strtolower($key);
        try {
            return DB::transaction(function () use ($equipment, $actor, $action, $key, $details, $operation): EquipmentAssignment {
                $unit = Equipment::withTrashed()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
                if ($unit->removed_at !== null) {
                    throw ValidationException::withMessages(['equipment' => 'Restore this equipment from Deleted Items first.']);
                }
                if ($key !== null && ($previous = $this->previousSubmission($key, $unit, $actor, $action, $details)) !== null) {
                    return $previous;
                }
                $assignment = $operation($unit);
                if ($key !== null) {
                    $submission = new EquipmentSubmission;
                    $submission->submission_key = $key;
                    $submission->action = $action;
                    $submission->assignment_id = $assignment->id;
                    $submission->user_id = $actor->id;
                    $submission->save();
                }

                return $assignment;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($key !== null && ($previous = $this->previousSubmission($key, $equipment, $actor, $action, $details)) !== null) {
                return $previous;
            }
            throw $exception;
        }
    }

    /** @param array<string, int|string|null> $details */
    private function previousSubmission(string $key, Equipment $equipment, User $actor, string $action, array $details): ?EquipmentAssignment
    {
        $submission = EquipmentSubmission::with('assignment')->where('submission_key', $key)->first();
        if ($submission === null) {
            return null;
        }
        $assignment = $submission->assignment;
        $matches = $submission->action === $action && $submission->user_id === $actor->id && $assignment->equipment_id === $equipment->id;
        foreach ($details as $field => $value) {
            $matches = $matches && $assignment->getAttribute($field) === $value;
        }
        if (! $matches) {
            throw ValidationException::withMessages(['submission_key' => 'This submission was already used for different details. Open the equipment page again.']);
        }
        $assignment->submissionReplayed = true;

        return $assignment;
    }
}
