<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EquipmentSubmission extends Model
{
    protected static function booted(): void
    {
        static::creating(function (EquipmentSubmission $submission): void {
            if (($submission->assignment_id === null) === ($submission->event_id === null)) {
                throw new LogicException('A submission must identify exactly one assignment or equipment event.');
            }
        });
        static::updating(function (): never {
            throw new LogicException('Equipment submissions cannot be rewritten.');
        });
        static::deleting(function (): never {
            throw new LogicException('Equipment submissions cannot be deleted.');
        });
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(EquipmentAssignment::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(EquipmentEvent::class);
    }
}
