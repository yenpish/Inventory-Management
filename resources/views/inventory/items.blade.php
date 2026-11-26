<x-app-layout title="Items">
    @can('manage-inventory')<div class="mb-4"><a class="button-primary" href="{{ route('catalog.create', ['kind' => 'items']) }}">Add item</a></div>@endcan
    <x-filters :reset-url="route('items.index')" placeholder="Item name or code">
        <x-select-filter name="category" label="Category" :options="$categoryOptions" placeholder="All categories" />
        <x-select-filter name="tracking_type" label="Item type" :options="['stock' => 'Stock', 'asset' => 'Asset']" placeholder="All types" />
        <x-status-filter />
    </x-filters>
    <x-form-errors />
    <x-record-selection kind="items" />
    <x-table-panel :records="$items" label="Items" empty-title="No items found" empty-description="">
        <table class="data-table" aria-label="Items">
            <thead><tr>@can('manage-inventory')
                    <th scope="col"><input type="checkbox" data-select-all aria-label="Select all displayed records" class="size-4 accent-emerald-700"></th>
                @endcan<th scope="col">Item</th><th scope="col">Category</th><th scope="col">Item type</th><th scope="col">Unit</th><th scope="col">Status</th>@can('manage-inventory')<th scope="col">Actions</th>@endcan</tr></thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        @can('manage-inventory')
                            <td data-label="Select"><div class="cell-content"><input type="checkbox" form="bulk-records" name="ids[]" value="{{ $item->id }}" data-record-select aria-label="Select {{ $item->name ?? $item->asset_tag }}" class="size-4 accent-emerald-700"></div></td>
                        @endcan
                        <td data-label="Item">
                            <div class="cell-content">
                                <a class="font-medium text-slate-900 hover:text-emerald-800 hover:underline" href="{{ route('items.show', $item) }}">{{ $item->name }}</a>
                                <p class="mt-1 font-mono text-xs text-slate-500">{{ $item->code }}</p>
                                @if($item->description)
                                    <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $item->description }}</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Category"><div class="cell-content">{{ $item->category->name }}@if($item->category->trashed())<p class="mt-1 text-xs text-amber-700">Archived category</p>@endif</div></td>
                        <td data-label="Item type"><div class="cell-content"><x-badge :tone="$item->tracking_type === 'stock' ? 'blue' : 'slate'">{{ ucfirst($item->tracking_type) }}</x-badge></div></td>
                        <td data-label="Unit"><span class="cell-content text-xs">{{ $item->unit_of_measure }}</span></td>
                        <td data-label="Status"><div class="cell-content"><x-status :record="$item" /></div></td>
                        @can('manage-inventory')
                            <td data-label="Actions"><x-record-row-actions :record="$item" kind="items" :eligibility="$recordActions[$item->id]" /></td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
