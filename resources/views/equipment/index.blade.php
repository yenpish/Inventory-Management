<x-app-layout title="Equipment">
    @can('manage-inventory')
        <div class="mb-4"><a href="{{ route('equipment.create') }}" class="button-primary">Register equipment</a></div>
    @endcan
    <x-filters :reset-url="route('equipment.index')" placeholder="Asset tag, serial, item, brand or model">
        <x-select-filter name="item" label="Asset item" :options="$itemOptions" placeholder="All asset items" />
        <x-select-filter name="location" label="Location" :options="$locationOptions" placeholder="All locations" />
        <x-select-filter name="status" label="Status" :options="$statusOptions" placeholder="All statuses" />
        <x-select-filter name="records" label="Records" :options="['current' => 'Current records', 'archived' => 'Archived records', 'all' => 'All records']" placeholder="Current records" />
    </x-filters>
    <x-table-panel :records="$equipment" label="Equipment" empty-title="No equipment registered" empty-description="">
        <table class="data-table" aria-label="Equipment">
            <thead>
                <tr>
                    <th scope="col" class="w-[22%]">Asset tag / serial</th>
                    <th scope="col" class="w-[22%]">Item</th>
                    <th scope="col" class="w-[18%]">Brand / model</th>
                    <th scope="col" class="w-[20%]">Location</th>
                    <th scope="col" class="w-[18%]">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($equipment as $unit)
                    <tr>
                        <td data-label="Asset tag / serial">
                            <div class="cell-content">
                                <a href="{{ route('equipment.show', $unit) }}" class="font-mono text-sm font-medium text-indigo-700 underline">{{ $unit->asset_tag }}</a>
                                @if($unit->trashed())<p class="text-xs text-amber-800">Archived</p>@endif
                                @can('manage-inventory')<a class="mt-1 inline-block text-xs font-medium text-slate-600 hover:underline" href="{{ route('records.show', ['equipment', $unit->id]) }}">Manage record</a>@endcan
                                @if($unit->serial_number)
                                    <p class="mt-1 text-xs text-slate-500">Serial: {{ $unit->serial_number }}</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Item">
                            <div class="cell-content">
                                <p class="font-medium text-slate-800">{{ $unit->item->name }}</p>
                                <p class="mt-1 font-mono text-xs text-slate-500">{{ $unit->item->code }}</p>
                                @if($unit->item->trashed())
                                    <p class="mt-1 text-xs text-amber-700">Archived item</p>
                                @elseif(!$unit->item->is_active)
                                    <p class="mt-1 text-xs text-amber-700">Inactive item</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Brand / model"><div class="cell-content"><p>{{ $unit->brand }}</p><p class="mt-1 text-xs text-slate-500">{{ $unit->model }}</p></div></td>
                        <td data-label="Location">
                            <div class="cell-content">
                                <p>{{ $unit->location->name }}</p>
                                <p class="mt-1 font-mono text-xs text-slate-500">{{ $unit->location->code }}</p>
                                @if($unit->location->trashed())
                                    <p class="mt-1 text-xs text-amber-700">Archived location</p>
                                @elseif(!$unit->location->is_active)
                                    <p class="mt-1 text-xs text-amber-700">Inactive location</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Status"><div class="cell-content"><x-badge :tone="match($unit->status) { 'available' => 'emerald', 'maintenance' => 'amber', default => 'slate' }">{{ $statusOptions[$unit->status] ?? $unit->status }}</x-badge></div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
