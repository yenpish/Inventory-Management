<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['submission_key', 'faulty_equipment_id', 'spare_equipment_id', 'returned_assignment_id', 'replacement_assignment_id', 'repair_event_id', 'spare_transfer_event_id', 'user_id', 'problem', 'reason', 'completed_at'])]
class EquipmentReplacement extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Replacement history cannot be rewritten.'));
        static::deleting(fn () => throw new LogicException('Replacement history cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime'];
    }

    public function faultyEquipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class)->withTrashed();
    }

    public function spareEquipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class)->withTrashed();
    }

    public function returnedAssignment(): BelongsTo
    {
        return $this->belongsTo(EquipmentAssignment::class);
    }

    public function replacementAssignment(): BelongsTo
    {
        return $this->belongsTo(EquipmentAssignment::class);
    }

    public function repairEvent(): BelongsTo
    {
        return $this->belongsTo(EquipmentEvent::class);
    }

    public function spareTransferEvent(): BelongsTo
    {
        return $this->belongsTo(EquipmentEvent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
