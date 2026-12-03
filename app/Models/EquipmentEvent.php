<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EquipmentEvent extends Model
{
    public bool $submissionReplayed = false;

    public const array Labels = ['registered' => 'Registered', 'transfer' => 'Transferred', 'repair' => 'Sent for repair', 'complete-repair' => 'Repair completed', 'retire' => 'Retired', 'dispose' => 'Disposed'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Equipment events cannot be rewritten.');
        });
        static::deleting(function (): never {
            throw new LogicException('Equipment history cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id')->withTrashed();
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id')->withTrashed();
    }
}
