@php
    $selectedItem = old('item_id', request('item'));
    $selectedLocation = old('location_id', request('location'));
@endphp
<x-app-layout title="Register equipment">
    <div class="mx-auto w-full max-w-3xl">
        <form action="{{ route('equipment.store') }}" method="POST" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <x-form-errors />
            @if($items->isEmpty() || $locations->isEmpty())
                <div role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <p>An active asset item and location are needed.</p>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                        @if($items->isEmpty())
                            <a href="{{ route('catalog.create', ['kind' => 'items']) }}" class="font-medium underline">Add asset item</a>
                        @endif
                        @if($locations->isEmpty())
                            <a href="{{ route('catalog.create', ['kind' => 'locations']) }}" class="font-medium underline">Add location</a>
                        @endif
                    </div>
                </div>
            @endif
            <div class="grid items-start gap-x-5 gap-y-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <label for="item_id" class="block text-sm font-medium">Asset item <x-required-mark /></label>
                    <select id="item_id" name="item_id" required class="form-control mt-1" aria-describedby="item-help" @if($errors->has('item_id')) aria-invalid="true" @endif>
                        <option value="">Choose an asset item</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}" @selected(is_scalar($selectedItem) && (string) $selectedItem === (string) $item->id)>{{ $item->code }} ({{ $item->name }})</option>
                        @endforeach
                    </select>
                    <p id="item-help" class="mt-1 text-xs text-slate-500">One registration per physical asset. Stock items are excluded.</p>
                </div>
                <div class="min-w-0">
                    <label for="location_id" class="block text-sm font-medium">Location <x-required-mark /></label>
                    <select id="location_id" name="location_id" required class="form-control mt-1" @if($errors->has('location_id')) aria-invalid="true" @endif>
                        <option value="">Choose a location</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected(is_scalar($selectedLocation) && (string) $selectedLocation === (string) $location->id)>{{ $location->name }} ({{ $location->code }})</option>
                        @endforeach
                    </select>
                </div>
                <x-record-input name="asset_tag" label="Asset tag" placeholder="e.g. EQ-0001" hint="Unique tag, saved in capitals." required />
                <x-record-input name="serial_number" label="Serial number" placeholder="Manufacturer's serial number" />
                <x-record-input name="brand" label="Brand" required />
                <x-record-input name="model" label="Model" required />
                <div class="min-w-0">
                    <label for="status" class="block text-sm font-medium">Status <x-required-mark /></label>
                    <select id="status" name="status" required class="form-control mt-1">
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', 'available') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-4">
                <button class="button-primary disabled:opacity-50" @disabled($items->isEmpty() || $locations->isEmpty())>Register equipment</button>
                <a href="{{ route('equipment.index') }}" class="button-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
