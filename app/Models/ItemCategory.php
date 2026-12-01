<?php

namespace App\Models;

use Database\Factories\ItemCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

#[Fillable(['code', 'name', 'description', 'is_active'])]
class ItemCategory extends Model
{
    /** @use HasFactory<ItemCategoryFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::restoring(function (self $record): void {
            if ($record->removed_at !== null) {
                throw ValidationException::withMessages(['record' => 'Restore this record from Deleted Items.']);
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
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
