<x-app-layout title="Categories">
    @can('manage-inventory')<div class="mb-4"><a class="button-primary" href="{{ route('catalog.create', ['kind' => 'categories']) }}">Add category</a></div>@endcan
    <x-filters :reset-url="route('categories.index')" placeholder="Category name or code"><x-status-filter /></x-filters>
    <x-form-errors />
    <x-record-selection kind="categories" />
    <x-table-panel :records="$categories" label="Categories" empty-title="No categories found" empty-description="">
        <table class="data-table" aria-label="Categories">
            <thead><tr>@can('manage-inventory')
                    <th scope="col"><input type="checkbox" data-select-all aria-label="Select all displayed records" class="size-4 accent-emerald-700"></th>
                @endcan<th scope="col">Category</th><th scope="col">Code</th><th scope="col">Items</th><th scope="col">Status</th>@can('manage-inventory')<th scope="col">Actions</th>@endcan</tr></thead>
            <tbody>
                @foreach($categories as $category)
                    <tr>
                        @can('manage-inventory')
                            <td data-label="Select"><div class="cell-content"><input type="checkbox" form="bulk-records" name="ids[]" value="{{ $category->id }}" data-record-select aria-label="Select {{ $category->name ?? $category->asset_tag }}" class="size-4 accent-emerald-700"></div></td>
                        @endcan
                        <td data-label="Category">
                            <div class="cell-content">
                                <p class="font-medium text-slate-800">{{ $category->name }}</p>
                                @if($category->description)
                                    <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $category->description }}</p>
                                @endif
                            </div>
                        </td>
                        <td data-label="Code"><span class="cell-content font-mono text-xs">{{ $category->code }}</span></td>
                        <td data-label="Items"><a href="{{ route('items.index', ['category' => $category->id]) }}" class="cell-content font-medium text-emerald-700 hover:underline">{{ $category->items_count }}</a></td>
                        <td data-label="Status"><div class="cell-content"><x-status :record="$category" /></div></td>
                        @can('manage-inventory')
                            <td data-label="Actions"><x-record-row-actions :record="$category" kind="categories" :eligibility="$recordActions[$category->id]" /></td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
