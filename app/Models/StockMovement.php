<?php

namespace App\Models;

use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable(['submission_key', 'item_id', 'location_id', 'user_id', 'type', 'quantity_change', 'quantity_before', 'quantity_after', 'occurred_at', 'reason', 'reference'])]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (StockMovement $movement): never {
            throw new LogicException('Stock movements are immutable. Record a correcting movement instead.');
        });

        static::deleting(function (StockMovement $movement): never {
            throw new LogicException('Stock movements cannot be deleted.');
        });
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

    public function outgoingTransfer(): HasOne
    {
        return $this->hasOne(StockTransfer::class, 'issue_movement_id');
    }

    public function incomingTransfer(): HasOne
    {
        return $this->hasOne(StockTransfer::class, 'receipt_movement_id');
    }

    public function physicalCount(): HasOne
    {
        return $this->hasOne(StockCount::class, 'movement_id');
    }

    public function displayId(): string
    {
        return '#'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** @return array{transaction: string, operation: ?string, reason: ?string, batch: ?string, stocktake: ?int} */
    public function presentation(): array
    {
        $transfer = $this->outgoingTransfer ?? $this->incomingTransfer;
        $details = [
            'transaction' => $transfer ? ($this->type === 'issue' ? 'Transfer out' : 'Transfer in') : match ($this->type) {
                'receipt' => 'Received', 'issue' => 'Issued', default => 'Adjusted',
            },
            'operation' => $transfer ? 'Transfer' : null,
            'reason' => $this->reason,
            'batch' => null,
            'stocktake' => null,
        ];
        if ($transfer !== null) {
            return $details;
        }

        $prefix = match ($this->type) {
            'receipt' => 'Bulk CSV receipt', 'issue' => 'Multiple-item issue', default => null,
        };
        if ($prefix !== null && preg_match('/\A'.$prefix.' ([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:\r?\n([\s\S]*))?\z/i', $this->reason ?? '', $match)) {
            return [...$details, 'operation' => $this->type === 'receipt' ? 'Bulk receipt' : 'Batch issue', 'reason' => $match[2] ?? null, 'batch' => $match[1]];
        }
        if ($this->type === 'adjustment' && $this->physicalCount !== null) {
            $stocktakeId = $this->physicalCount->stocktakeEntry?->stocktake_id;

            return [...$details, 'operation' => $stocktakeId === null ? 'Physical count' : 'Stocktake', 'stocktake' => $stocktakeId];
        }

        return $details;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_change' => 'decimal:4',
            'quantity_before' => 'decimal:4',
            'quantity_after' => 'decimal:4',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
