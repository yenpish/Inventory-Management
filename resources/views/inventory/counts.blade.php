<x-app-layout title="Count history" :back-url="route('stocktakes.index')" back-label="Stocktakes">
    <x-filters :reset-url="route('counts.index')" placeholder="Item or count reason"><x-select-filter name="location" label="Location" :options="$locationOptions" placeholder="All locations" /></x-filters>
    <x-table-panel :records="$counts" label="Count history" empty-title="No stock counts recorded" empty-description="">

        <table class="data-table wide-data-table table-middle" aria-label="Stock counts"><thead><tr><th scope="col" class="w-[20%]">Date / recorded by</th><th scope="col" class="w-[35%]">Item / location</th><th scope="col" class="numeric-cell w-[20%]">Recorded → counted</th><th scope="col" class="w-[25%]">Correction / reason</th></tr></thead><tbody>
            @foreach($counts as $count)
                <tr><td data-label="Date / recorded by"><div class="cell-content"><p>{{ $count->occurred_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $count->user->name }}</p></div></td><td data-label="Item / location"><div class="cell-content"><a class="text-emerald-800 hover:underline" href="{{ route('items.show', $count->item) }}">{{ $count->item->name }}</a><p class="text-xs text-slate-500"><a class="hover:underline" href="{{ route('locations.show', $count->location) }}">{{ $count->location->name }}</a></p></div></td><td data-label="Recorded → counted" class="numeric-cell"><div class="cell-content font-mono">{{ \App\QuantityFormatter::format($count->recorded_quantity) }} → {{ \App\QuantityFormatter::format($count->counted_quantity) }}<p class="text-xs">{{ $count->item->unit_of_measure }}</p></div></td><td data-label="Correction / reason"><div class="cell-content"><p class="font-mono">{{ \App\QuantityFormatter::format($count->difference) }}</p><p class="text-xs">{{ $count->reason }}</p><p class="text-xs text-slate-500">{{ $count->movement_id ? 'Adjustment #'.$count->movement_id : 'No correction needed' }}</p></div></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
