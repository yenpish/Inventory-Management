<x-app-layout title="Locations">
    @can('manage-inventory')<div class="mb-4"><a class="button-primary" href="{{ route('catalog.create', ['kind' => 'locations']) }}">Add location</a></div>@endcan
    <x-filters :reset-url="route('locations.index')" placeholder="Location name or code"><x-status-filter /></x-filters>
    <x-record-selection kind="locations" :records="$locations" />
    <x-table-panel :records="$locations" label="Locations" empty-title="No locations found" empty-description="">
        <table class="data-table wide-data-table table-middle" aria-label="Locations">
            <thead><tr>@can('manage-inventory')
                    <th scope="col"><span class="sr-only">Selection</span></th>
                @endcan<th scope="col">Location</th><th scope="col" class="w-[14%]">Code</th><th scope="col" class="w-[20%]">Part of</th><th scope="col" class="numeric-cell w-28">Sub-locations</th><th scope="col" class="status-cell w-24">Status</th>@can('manage-inventory')<th scope="col" class="actions-heading">Actions</th>@endcan</tr></thead>
            <tbody>
                @foreach($locations as $location)
                    <tr>
                        @can('manage-inventory')
                            <td data-label="" data-selection-cell><div class="cell-content"><label class="record-select-target"><input type="checkbox" form="bulk-records" name="ids[]" value="{{ $location->id }}" data-record-select aria-label="Select {{ $location->name ?? $location->asset_tag }}" class="size-4 accent-emerald-700"></label></div></td>
                        @endcan
                        <td data-record-identity data-label="Location">
                            <div class="cell-content">
                                <a class="font-medium text-slate-900 hover:text-emerald-800 hover:underline" href="{{ route('locations.show', $location) }}">{{ $location->name }}</a>
                                @if($location->description)
                                    <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $location->description }}</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Code"><span class="cell-content font-mono text-xs">{{ $location->code }}</span></td>
                        <td data-label="Part of"><div class="cell-content">{{ $location->parent?->name ?? 'Top-level location' }}@if($location->parent?->trashed())<p class="mt-1 text-xs text-amber-700">Parent location archived</p>@endif</div></td>
                        <td data-label="Sub-locations" class="numeric-cell"><span class="cell-content tabular-nums">{{ $location->children_count }}</span></td>
                        <td data-label="Status" class="status-cell"><div class="cell-content"><x-status :record="$location" /></div></td>
                        @can('manage-inventory')
                            <td data-label="Actions" data-actions-cell><x-record-row-actions :record="$location" kind="locations" :eligibility="$recordActions[$location->id]" /></td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
