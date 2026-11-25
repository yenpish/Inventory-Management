<x-app-layout title="Stock counts">
    <div class="mb-3 flex flex-wrap items-center gap-3 text-xs text-slate-500"><span>Point-in-time observations · Malaysian time</span>@can('manage-inventory')<a class="button-primary" href="{{ route('counts.create') }}">Stock count</a>@endcan<a class="button-secondary" href="{{ route('balances.index') }}">Current Stock</a></div>
    <x-table-panel :records="$counts" label="Stock counts" empty-title="No stock counts recorded" empty-description="">
        <table class="data-table wide-data-table" aria-label="Stock counts"><thead><tr><th scope="col">Date / recorded by</th><th scope="col">Item / location</th><th scope="col">Recorded → counted</th><th scope="col">Correction / reason</th></tr></thead><tbody>
            @foreach($counts as $count)
                <tr><td data-label="Date / recorded by"><div class="cell-content"><p>{{ $count->occurred_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $count->user->name }}</p></div></td><td data-label="Item / location"><div class="cell-content">{{ $count->item->name }}<p class="text-xs text-slate-500">{{ $count->location->name }}</p></div></td><td data-label="Recorded → counted"><div class="cell-content font-mono">{{ \App\QuantityFormatter::format($count->recorded_quantity) }} → {{ \App\QuantityFormatter::format($count->counted_quantity) }}<p class="text-xs">{{ $count->item->unit_of_measure }}</p></div></td><td data-label="Correction / reason"><div class="cell-content"><p class="font-mono">{{ \App\QuantityFormatter::format($count->difference) }}</p><p class="text-xs">{{ $count->reason }}</p><p class="text-xs text-slate-500">{{ $count->movement_id ? 'Adjustment #'.$count->movement_id : 'No correction needed' }}</p></div></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
