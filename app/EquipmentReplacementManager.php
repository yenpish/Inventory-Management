<?php

namespace App;

use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EquipmentReplacementManager
{
    public function __construct(private EquipmentAssignmentManager $assignments, private EquipmentLifecycleManager $lifecycle, private RecordBatchManager $operations) {}

    public function preview(int $faultyId, int $spareId, ?int $repairLocation, ?int $spareLocation, string $problem, string $reason): array
    {
        $faulty = Equipment::with(['item', 'location', 'currentAssignment'])->findOrFail($faultyId);
        $spare = Equipment::with(['item', 'location', 'currentAssignment'])->findOrFail($spareId);
        $this->eligible($faulty, $spare);
        $destinations = Location::whereIn('id', [$repairLocation ?? $faulty->location_id, $spareLocation ?? $spare->location_id])->where('is_active', true)->get()->keyBy('id');
        $repair = $destinations->get($repairLocation ?? $faulty->location_id);
        $delivery = $destinations->get($spareLocation ?? $spare->location_id);
        if ($repair === null || $delivery === null) {
            throw ValidationException::withMessages(['location_id' => 'Choose active, unarchived destinations.']);
        }
        if (trim($problem) === '' || trim($reason) === '' || mb_strlen($problem) > 1000 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Provide the problem and replacement reason, up to 1000 characters each.']);
        }

        return ['purpose' => 'replacement', 'faulty_id' => $faulty->id, 'spare_id' => $spare->id, 'faulty_tag' => $faulty->asset_tag, 'spare_tag' => $spare->asset_tag, 'faulty_snapshot' => hash('sha256', json_encode($faulty->getAttributes(), JSON_THROW_ON_ERROR)), 'spare_snapshot' => hash('sha256', json_encode($spare->getAttributes(), JSON_THROW_ON_ERROR)), 'assignment_id' => $faulty->currentAssignment->id, 'recipient' => $faulty->currentAssignment->recipient_name, 'department' => $faulty->currentAssignment->recipient_department, 'repair_location' => $repair->id, 'spare_location' => $delivery->id, 'faulty_from' => $faulty->location->name, 'spare_from' => $spare->location->name, 'repair_to' => $repair->name, 'spare_to' => $delivery->name, 'problem' => trim($problem), 'reason' => trim($reason)];
    }

    private function eligible(Equipment $faulty, Equipment $spare): void
    {
        if ($faulty->id === $spare->id || $faulty->trashed() || $spare->trashed() || $faulty->status !== 'assigned' || $faulty->currentAssignment === null || $spare->status !== 'available' || $spare->currentAssignment !== null || $faulty->item_id !== $spare->item_id) {
            throw ValidationException::withMessages(['equipment' => 'Choose an assigned faulty unit and an available spare of the same asset item.']);
        }
        foreach ([$faulty, $spare] as $unit) {
            if ($unit->item->trashed() || ! $unit->item->is_active || $unit->item->tracking_type !== 'asset' || $unit->location->trashed() || ! $unit->location->is_active) {
                throw ValidationException::withMessages(['equipment' => 'Both units need an active asset item and location.']);
            }
        }
    }

    public function confirm(User $actor, array $scope): ?EquipmentReplacement
    {
        $this->operations->execute($actor, $scope, function () use ($actor, $scope): int {
            $units = Equipment::withTrashed()->whereIn('id', [$scope['faulty_id'], $scope['spare_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $faulty = $units->get($scope['faulty_id']);
            $spare = $units->get($scope['spare_id']);
            if ($faulty === null || $spare === null || hash('sha256', json_encode($faulty->getAttributes(), JSON_THROW_ON_ERROR)) !== $scope['faulty_snapshot'] || hash('sha256', json_encode($spare->getAttributes(), JSON_THROW_ON_ERROR)) !== $scope['spare_snapshot']) {
                throw ValidationException::withMessages(['equipment' => 'Equipment changed after review. Nothing changed. Review again.']);
            }
            $items = Item::withTrashed()->whereIn('id', [$faulty->item_id, $spare->item_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $places = Location::withTrashed()->whereIn('id', [$faulty->location_id, $spare->location_id, $scope['repair_location'], $scope['spare_location']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ([$faulty, $spare] as $unit) {
                $unit->setRelation('item', $items->get($unit->item_id));
                $unit->setRelation('location', $places->get($unit->location_id));
                $unit->setRelation('currentAssignment', $unit->currentAssignment()->lockForUpdate()->first());
            }
            $this->eligible($faulty, $spare);
            if ($faulty->currentAssignment->id !== $scope['assignment_id']) {
                throw ValidationException::withMessages(['equipment' => 'The recipient changed after review. Review again.']);
            }
            foreach ([$scope['repair_location'], $scope['spare_location']] as $id) {
                $place = $places->get($id);
                if ($place === null || $place->trashed() || ! $place->is_active) {
                    throw ValidationException::withMessages(['location_id' => 'A destination is no longer available. Nothing changed.']);
                }
            }
            $returned = $this->assignments->returnEquipment($faulty, $faulty->currentAssignment, $actor, (string) Str::uuid());
            $repair = $this->lifecycle->record($faulty, 'repair', $places[$scope['repair_location']], $scope['problem'], $actor, (string) Str::uuid());
            $transfer = $spare->location_id === $scope['spare_location'] ? null : $this->lifecycle->record($spare, 'transfer', $places[$scope['spare_location']], $scope['reason'], $actor, (string) Str::uuid());
            $assigned = $this->assignments->assign($spare, $scope['recipient'], $scope['department'], $actor, (string) Str::uuid());
            EquipmentReplacement::create(['submission_key' => $scope['key'], 'faulty_equipment_id' => $faulty->id, 'spare_equipment_id' => $spare->id, 'returned_assignment_id' => $returned->id, 'replacement_assignment_id' => $assigned->id, 'repair_event_id' => $repair->id, 'spare_transfer_event_id' => $transfer?->id, 'user_id' => $actor->id, 'problem' => $scope['problem'], 'reason' => $scope['reason'], 'completed_at' => now()]);

            return 1;
        });

        return EquipmentReplacement::where('submission_key', $scope['key'])->first();
    }
}
