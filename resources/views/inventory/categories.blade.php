<x-app-layout title="Categories">
    @can('manage-inventory')<div class="mb-4"><a class="button-primary" href="{{ route('catalog.create', ['kind' => 'categories']) }}">Add category</a></div>@endcan
    <x-filters :reset-url="route('categories.index')" placeholder="Category name or code"><x-status-filter /></x-filters>
    <x-record-selection kind="categories" :records="$categories" />
    <x-table-panel :records="$categories" label="Categories" empty-title="No categories found" empty-description="">
        <table class="data-table wide-data-table table-middle" aria-label="Categories">
            <thead><tr>@can('manage-inventory')
                    <th scope="col"><span class="sr-only">Selection</span></th>
                @endcan<th scope="col">Category</th><th scope="col" class="w-[20%]">Code</th><th scope="col" class="numeric-cell w-24">Items</th><th scope="col" class="status-cell w-24">Status</th>@can('manage-inventory')<th scope="col" class="actions-heading">Actions</th>@endcan</tr></thead>
            <tbody>
                @foreach($categories as $category)
                    <tr>
                        @can('manage-inventory')
                            <td data-label="" data-selection-cell><div class="cell-content"><label class="record-select-target"><input type="checkbox" form="bulk-records" name="ids[]" value="{{ $category->id }}" data-record-select aria-label="Select {{ $category->name ?? $category->asset_tag }}" class="size-4 accent-emerald-700"></label></div></td>
                        @endcan
                        <td data-record-identity data-label="Category">
                            <div class="cell-content">
                                <p class="font-medium text-slate-800">{{ $category->name }}</p>
                                @if($category->description)
                                    <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $category->description }}</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Code"><span class="cell-content font-mono text-xs">{{ $category->code }}</span></td>
                        <td data-label="Items" class="numeric-cell"><a href="{{ route('items.index', ['category' => $category->id]) }}" class="cell-content font-medium text-emerald-700 hover:underline">{{ $category->items_count }}</a></td>
                        <td data-label="Status" class="status-cell"><div class="cell-content"><x-status :record="$category" /></div></td>
                        @can('manage-inventory')
                            <td data-label="Actions" data-actions-cell><x-record-row-actions :record="$category" kind="categories" :eligibility="$recordActions[$category->id]" /></td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
