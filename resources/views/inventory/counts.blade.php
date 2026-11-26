<x-app-layout title="Count history">
    <x-stock-navigation />
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><p class="text-xs text-slate-500">Physical observations, recorded quantities and corrections · Malaysian time</p>@if($counts->isNotEmpty())@can('manage-inventory')<a class="button-primary" href="{{ route('counts.create') }}">New stock count</a>@endcan @endif</div>
    <x-filters :reset-url="route('counts.index')" placeholder="Item or count reason"><x-select-filter name="location" label="Location" :options="$locationOptions" placeholder="All locations" /></x-filters>
    <x-table-panel :records="$counts" label="Count history" empty-title="No stock counts recorded" empty-description="Record a physical count to compare what remains with the recorded quantity. Confirmed observations and corrections will appear here.">
        <x-slot:emptyActions>@can('manage-inventory')<a class="button-primary" href="{{ route('counts.create') }}">New stock count</a>@endcan</x-slot:emptyActions>
        <table class="data-table wide-data-table" aria-label="Stock counts"><thead><tr><th scope="col">Date / recorded by</th><th scope="col">Item / location</th><th scope="col">Recorded → counted</th><th scope="col">Correction / reason</th></tr></thead><tbody>
            @foreach($counts as $count)
                <tr><td data-label="Date / recorded by"><div class="cell-content"><p>{{ $count->occurred_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $count->user->name }}</p></div></td><td data-label="Item / location"><div class="cell-content">{{ $count->item->name }}<p class="text-xs text-slate-500">{{ $count->location->name }}</p></div></td><td data-label="Recorded → counted"><div class="cell-content font-mono">{{ \App\QuantityFormatter::format($count->recorded_quantity) }} → {{ \App\QuantityFormatter::format($count->counted_quantity) }}<p class="text-xs">{{ $count->item->unit_of_measure }}</p></div></td><td data-label="Correction / reason"><div class="cell-content"><p class="font-mono">{{ \App\QuantityFormatter::format($count->difference) }}</p><p class="text-xs">{{ $count->reason }}</p><p class="text-xs text-slate-500">{{ $count->movement_id ? 'Adjustment #'.$count->movement_id : 'No correction needed' }}</p></div></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
