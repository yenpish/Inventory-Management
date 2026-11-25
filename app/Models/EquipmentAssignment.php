<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EquipmentAssignment extends Model
{
    public bool $submissionReplayed = false;

    protected static function booted(): void
    {
        static::updating(function (EquipmentAssignment $assignment): void {
            if ($assignment->getOriginal('returned_at') !== null || $assignment->isDirty(['equipment_id', 'recipient_name', 'recipient_department', 'assigned_at', 'assigned_by']) || $assignment->returned_at === null || $assignment->returned_by === null || $assignment->active_equipment_id !== null) {
                throw new LogicException('Assignment history cannot be rewritten.');
            }
        });
        static::deleting(function (): never {
            throw new LogicException('Assignment history cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return ['assigned_at' => 'immutable_datetime', 'returned_at' => 'immutable_datetime'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class)->withTrashed();
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }
}
