<?php

namespace App\Models;

use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

#[Fillable(['code', 'name', 'item_category_id', 'tracking_type', 'unit_of_measure', 'description', 'is_active'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::restoring(function (self $record): void {
            if ($record->removed_at !== null) {
                throw ValidationException::withMessages(['record' => 'Restore this record from Deleted Items.']);
            }
        });

        static::saving(function (Item $item): void {
            if ($item->exists && $item->isDirty('tracking_type') && $item->equipment()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['tracking_type' => 'The item type cannot change while registered equipment depends on it.']);
            }
        });
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id')->withTrashed();
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'removed_at' => 'immutable_datetime',
            'archived_before_removal' => 'boolean',
        ];
    }
}
