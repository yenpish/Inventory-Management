<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EquipmentSubmission extends Model
{
    protected static function booted(): void
    {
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
}
