<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipmentFilterRequest;
use App\Http\Requests\EquipmentMetadataRequest;
use App\Http\Requests\StoreEquipmentRequest;
use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\Item;
use App\Models\Location;
use App\RecordManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EquipmentController extends Controller
{
    public function edit(Equipment $equipment): View
    {
        return view('equipment.edit', ['unit' => $equipment]);
    }

    public function update(EquipmentMetadataRequest $request, Equipment $equipment): RedirectResponse
    {
        DB::transaction(function () use ($equipment, $request): void {
            $unit = Equipment::whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            $unit->fill($request->validated())->save();
        }, attempts: 3);

        return to_route('equipment.show', $equipment)->with('status', 'Equipment details updated.');
    }

    public function index(EquipmentFilterRequest $request): View
    {
        $search = trim($request->validated('q') ?? '');
        $equipment = Equipment::with(['item', 'location'])->whereNull('equipment.removed_at')
            ->when($request->validated('operational'), fn (Builder $query) => $query->operational())
            ->when($request->validated('operational') && $request->validated('status') === 'available', fn (Builder $query) => $query->whereDoesntHave('currentAssignment'))
            ->when($request->validated('records') === 'archived', fn (Builder $query) => $query->onlyTrashed())
            ->when($request->validated('records') === 'all', fn (Builder $query) => $query->withTrashed())
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('asset_tag', 'like', '%'.$search.'%')
                        ->orWhere('serial_number', 'like', '%'.$search.'%')
                        ->orWhere('brand', 'like', '%'.$search.'%')
                        ->orWhere('model', 'like', '%'.$search.'%')
                        ->orWhereHas('item', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($search): void {
                            $query->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%');
                        }));
                });
            })
            ->when($request->validated('item'), fn (Builder $query, string $id): Builder => $query->where('item_id', $id))
            ->when($request->validated('location'), fn (Builder $query, string $id): Builder => $query->where('location_id', $id))
            ->when($request->validated('status'), fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->orderBy('asset_tag')->orderBy('id')->paginate(20)->withQueryString();

        return view('equipment.index', [
            'equipment' => $equipment,
            'hasEquipment' => Equipment::withTrashed()->whereNull('removed_at')->exists(),
            'recordActions' => auth()->user()->can('manage-inventory') ? app(RecordManager::class)->actions($equipment->getCollection()) : [],
            'itemOptions' => Item::withTrashed()->whereNull('removed_at')->where('tracking_type', 'asset')->orderBy('name')->pluck('name', 'id'),
            'locationOptions' => Location::withTrashed()->whereNull('removed_at')->orderBy('name')->pluck('name', 'id'),
            'statusOptions' => Equipment::Statuses,
        ]);
    }

    public function create(): View
    {
        return view('equipment.create', [
            'items' => Item::where('tracking_type', 'asset')->where('is_active', true)->orderBy('name')->get(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'statusOptions' => Equipment::RegistrationStatuses,
        ]);
    }

    public function store(StoreEquipmentRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $data = $request->validated();
                $item = Item::withTrashed()->whereKey($data['item_id'])->lockForUpdate()->first();
                $location = Location::withTrashed()->whereKey($data['location_id'])->lockForUpdate()->first();
                if ($item === null || $item->trashed() || ! $item->is_active || $item->tracking_type !== 'asset') {
                    throw ValidationException::withMessages(['item_id' => 'Choose an active asset item.']);
                }
                if ($location === null || $location->trashed() || ! $location->is_active) {
                    throw ValidationException::withMessages(['location_id' => 'Choose an active location.']);
                }
                $equipment = Equipment::create($data);
                $event = new EquipmentEvent;
                $event->equipment_id = $equipment->id;
                $event->user_id = $request->user()->id;
                $event->action = 'registered';
                $event->from_location_id = $equipment->location_id;
                $event->to_location_id = $equipment->location_id;
                $event->status_before = $equipment->status;
                $event->status_after = $equipment->status;
                $event->reason = 'Initial state: '.Equipment::Statuses[$equipment->status];
                $event->occurred_at = $equipment->created_at;
                $event->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['asset_tag' => 'This asset tag is already registered.']);
        }

        return to_route('equipment.index', ['q' => $request->validated('asset_tag')])->with('status', 'Equipment '.$request->validated('asset_tag').' registered.');
    }
}
