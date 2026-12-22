<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class StockCount extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Stock counts cannot be rewritten. Record another count.');
        });
        static::deleting(function (): never {
            throw new LogicException('Stock counts cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return ['recorded_quantity' => 'decimal:4', 'counted_quantity' => 'decimal:4', 'difference' => 'decimal:4', 'minimum_quantity' => 'decimal:4', 'occurred_at' => 'immutable_datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function stocktakeEntry(): HasOne
    {
        return $this->hasOne(StocktakeEntry::class);
    }
}
