<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
        'disposed' => 'Disposed',
    ];

    public const array RegistrationStatuses = ['available' => 'Available', 'maintenance' => 'Maintenance', 'retired' => 'Retired'];

    private bool $applyingEvent = false;

    protected static function booted(): void
    {
        static::restoring(function (self $record): void {
            if ($record->removed_at !== null) {
                throw ValidationException::withMessages(['record' => 'Restore this record from Deleted Items.']);
            }
        });

        static::saving(function (Equipment $equipment): void {
            if (! $equipment->exists && ! array_key_exists($equipment->status, self::RegistrationStatuses)) {
                throw ValidationException::withMessages(['status' => 'Choose a registration status.']);
            }
            if ($equipment->exists && ! $equipment->applyingEvent) {
                if ($equipment->isDirty('location_id')) {
                    throw ValidationException::withMessages(['location_id' => 'Use Transfer to change the equipment location.']);
                }
                if ($equipment->isDirty('status') && ! in_array([$equipment->getOriginal('status'), $equipment->status], [['available', 'assigned'], ['assigned', 'available']], true)) {
                    throw ValidationException::withMessages(['status' => 'Use a repair or retirement action to change this status.']);
                }
            }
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

    #[Scope]
    protected function operational(Builder $query): Builder
    {
        return $query->whereHas('item', fn (Builder $query) => $query->whereNull('items.deleted_at')->where('is_active', true)->where('tracking_type', 'asset'))->whereHas('location', fn (Builder $query) => $query->whereNull('locations.deleted_at')->where('is_active', true));
    }

    protected function casts(): array
    {
        return ['removed_at' => 'immutable_datetime', 'archived_before_removal' => 'boolean'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EquipmentAssignment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EquipmentEvent::class);
    }

    /** @return list<string> */
    public function availableActions(): array
    {
        return match ($this->status) {
            'available' => ['transfer', 'repair', 'retire'],
            'assigned' => ['transfer'],
            'maintenance' => ['transfer', 'complete-repair', 'retire'],
            'retired' => ['dispose'],
            default => [],
        };
    }

    public function applyEvent(EquipmentEvent $event): void
    {
        if (! $event->exists || ! $event->wasRecentlyCreated || $event->equipment_id !== $this->id || $event->status_before !== $this->status || $event->from_location_id !== $this->location_id || $this->events()->max('id') !== $event->id) {
            throw ValidationException::withMessages(['equipment' => 'The equipment state changed. Reload this page.']);
        }
        $this->status = $event->status_after;
        $this->location_id = $event->to_location_id;
        $this->applyingEvent = true;
        try {
            $this->save();
        } finally {
            $this->applyingEvent = false;
        }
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
