<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

#[Fillable(['item_id', 'asset_tag', 'serial_number', 'brand', 'model', 'location_id', 'status'])]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory, SoftDeletes;

    public const array Statuses = [
        'available' => 'Available',
        'assigned' => 'Assigned',
        'maintenance' => 'Maintenance',
        'retired' => 'Retired',
    ];

    public const array RegistrationStatuses = ['available' => 'Available', 'maintenance' => 'Maintenance', 'retired' => 'Retired'];

    protected static function booted(): void
    {
        static::saving(function (Equipment $equipment): void {
            if (! $equipment->exists || $equipment->isDirty('status')) {
                $assigned = $equipment->exists && $equipment->currentAssignment()->exists();
                if (($equipment->status === 'assigned') !== $assigned) {
                    throw ValidationException::withMessages(['status' => 'Use the assignment or return action to change assignment status.']);
                }
            }
        });
        static::deleting(function (Equipment $equipment): void {
            if ($equipment->currentAssignment()->exists()) {
                throw ValidationException::withMessages(['equipment' => 'Return this equipment before archiving it.']);
            }
        });
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EquipmentAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(EquipmentAssignment::class)->whereNull('returned_at');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }
}
