<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockTransfer extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Stock transfers cannot be rewritten.');
        });
        static::deleting(function (): never {
            throw new LogicException('Stock transfers cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'occurred_at' => 'immutable_datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id')->withTrashed();
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function issueMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'issue_movement_id');
    }

    public function receiptMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'receipt_movement_id');
    }
}
