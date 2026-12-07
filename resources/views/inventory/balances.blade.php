<x-app-layout title="Current Stock">
    @can('manage-inventory')<div class="mb-3"><x-stock-actions><x-slot:afterReceive><a class="button-secondary" href="{{ route('bulk-receipts.create') }}">Bulk receive</a></x-slot:afterReceive><a class="button-secondary" href="{{ route('minimums.edit') }}">Set minimum</a></x-stock-actions></div>@endcan
    <x-filters :reset-url="route('balances.index')" placeholder="Item or location">
        @if(request('operational'))<input type="hidden" name="operational" value="1">@endif
        <x-select-filter name="count_status" label="Physical count" :options="['never' => 'Never counted']" placeholder="All positions" />
        <x-select-filter name="location" label="Location" :options="$locationOptions" placeholder="All locations" />
        <x-select-filter name="balance" label="Stock level" :options="['positive' => 'In stock', 'zero' => 'Out of stock', 'low' => 'Below minimum']" placeholder="All stock levels" />
    </x-filters>
    @if(request('balance') === 'low')<p class="mb-3 text-xs text-slate-500">Restock watchlist · Below minimum</p>@endif
    <x-table-panel :records="$balances" label="Current Stock" :filtered-empty-title="request('balance') === 'low' ? ($minimumPositionCount === 0 ? 'No minimum levels configured' : ($lowPositionCount === 0 ? 'No stock below minimum' : 'No matching stock below minimum')) : null" :filtered-empty-description="request('balance') === 'low' && $minimumPositionCount === 0 ? 'Minimums apply to individual item/location positions.' : null" empty-title="No stock found" empty-description="">
        <x-stock-positions :balances="$balances" />
    </x-table-panel>
</x-app-layout>
