<x-app-layout title="Current Stock">
    <x-stock-navigation />
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">Recorded quantities. A physical count confirms what remains.</p><x-stock-actions /></div>
    <x-filters :reset-url="route('balances.index')" placeholder="Item or location">
        <x-select-filter name="location" label="Location" :options="$locationOptions" placeholder="All locations" />
        <x-select-filter name="balance" label="Stock level" :options="['positive' => 'In stock', 'zero' => 'Out of stock', 'low' => 'Below minimum']" placeholder="All stock levels" />
    </x-filters>
    <x-table-panel :records="$balances" label="Current Stock" empty-title="No stock found" empty-description="Receive stock or record a count to establish a balance.">
        <x-stock-positions :balances="$balances" />
    </x-table-panel>
</x-app-layout>
