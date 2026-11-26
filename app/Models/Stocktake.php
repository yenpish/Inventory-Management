<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['submission_key', 'location_id', 'user_id', 'reason', 'completed_at'])]
class Stocktake extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Completed stocktakes cannot be rewritten.'));
        static::deleting(fn () => throw new LogicException('Completed stocktakes cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StocktakeEntry::class);
    }
}
