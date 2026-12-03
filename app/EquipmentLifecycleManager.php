<?php

namespace App;

use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\EquipmentSubmission;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EquipmentLifecycleManager
{
    public function record(Equipment $equipment, string $action, ?Location $destination, string $reason, User $actor, string $submissionKey): EquipmentEvent
    {
        if (! in_array($action, ['transfer', 'repair', 'complete-repair', 'retire', 'dispose'], true) || ! Str::isUuid($submissionKey) || trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Choose an action and provide a reason with a valid submission.']);
        }
        if (in_array($action, ['retire', 'dispose'], true) && $destination !== null) {
            throw ValidationException::withMessages(['location_id' => 'This action does not move equipment.']);
        }
        $key = strtolower($submissionKey);
        $reason = trim($reason);
        try {
            return DB::transaction(function () use ($equipment, $action, $destination, $reason, $actor, $key): EquipmentEvent {
                $unit = Equipment::withTrashed()->whereKey($equipment->id)->lockForUpdate()->firstOrFail();
                if (($previous = $this->previous($key, $unit, $action, $destination, $reason, $actor)) !== null) {
                    return $previous;
                }
                $item = Item::withTrashed()->whereKey($unit->item_id)->lockForUpdate()->firstOrFail();
                $locations = Location::withTrashed()->whereIn('id', array_filter([$unit->location_id, $destination?->id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $target = $destination === null ? null : $locations->get($destination->id);
                if ($unit->trashed()) {
                    throw ValidationException::withMessages(['equipment' => 'Archived equipment cannot be changed.']);
                }
                if ($target !== null && ($target->trashed() || ! $target->is_active)) {
                    throw ValidationException::withMessages(['location_id' => 'Choose an active location.']);
                }
                if ($destination !== null && $target === null) {
                    throw ValidationException::withMessages(['location_id' => 'Choose an existing location.']);
                }
                if (in_array($action, ['transfer', 'repair', 'complete-repair'], true) && ($item->trashed() || ! $item->is_active || $item->tracking_type !== 'asset')) {
                    throw ValidationException::withMessages(['equipment' => 'An active asset item is required.']);
                }
                $next = match ($action) {
                    'transfer' => in_array($unit->status, ['available', 'assigned', 'maintenance'], true) ? $unit->status : null,
                    'repair' => $unit->status === 'available' ? 'maintenance' : null,
                    'complete-repair' => $unit->status === 'maintenance' ? 'available' : null,
                    'retire' => in_array($unit->status, ['available', 'maintenance'], true) ? 'retired' : null,
                    'dispose' => $unit->status === 'retired' ? 'disposed' : null,
                };
                if ($next === null || ($action !== 'transfer' && $unit->currentAssignment()->exists())) {
                    throw ValidationException::withMessages(['equipment' => 'This action is not available. Return assigned equipment first.']);
                }
                if ($action === 'transfer' && ($target === null || $target->id === $unit->location_id)) {
                    throw ValidationException::withMessages(['location_id' => 'Choose a different destination.']);
                }
                $event = new EquipmentEvent;
                $event->equipment_id = $unit->id;
                $event->user_id = $actor->id;
                $event->action = $action;
                $event->from_location_id = $unit->location_id;
                $event->to_location_id = $target?->id ?? $unit->location_id;
                $event->status_before = $unit->status;
                $event->status_after = $next;
                $event->reason = $reason;
                $event->occurred_at = now('UTC');
                $event->save();
                $unit->applyEvent($event);
                $submission = new EquipmentSubmission;
                $submission->submission_key = $key;
                $submission->action = $action;
                $submission->user_id = $actor->id;
                $submission->event_id = $event->id;
                $submission->save();

                return $event;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (($previous = $this->previous($key, $equipment, $action, $destination, $reason, $actor)) !== null) {
                return $previous;
            }
            throw $exception;
        }
    }

    private function previous(string $key, Equipment $equipment, string $action, ?Location $destination, string $reason, User $actor): ?EquipmentEvent
    {
        $submission = EquipmentSubmission::with('event')->where('submission_key', $key)->first();
        if ($submission === null) {
            return null;
        }
        $event = $submission->event;
        $matches = $submission->action === $action && $submission->user_id === $actor->id && $event !== null && $event->equipment_id === $equipment->id && $event->reason === $reason && $event->to_location_id === ($destination?->id ?? $event->from_location_id);
        if (! $matches) {
            throw ValidationException::withMessages(['submission_key' => 'This submission was used for different details. Open a new action form.']);
        }
        $event->submissionReplayed = true;

        return $event;
    }
}
