<x-app-layout :title="'Stocktake #'.$session->id">
    <h2 class="mb-2 text-lg font-semibold">Stocktake #{{ $session->id }} · {{ $session->location->name }}</h2>
    <p class="text-sm text-slate-600">{{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i:s') }} · {{ $session->user->name }}</p>
    <p class="my-3 text-sm">{{ $session->reason }}</p>
    <p class="mb-4 text-sm font-medium">{{ $session->entries->count() }} counted · {{ $session->entries->filter(fn ($entry) => $entry->observation->difference !== '0.0000')->count() }} {{ $session->entries->filter(fn ($entry) => $entry->observation->difference !== '0.0000')->count() === 1 ? 'discrepancy' : 'discrepancies' }}</p>
    <div class="mb-3 flex flex-wrap gap-2 print:hidden"><button class="button-secondary" data-print>Print report</button><a class="button-secondary" href="{{ route('stocktakes.index') }}">Stocktakes</a></div>
    <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table" aria-label="Completed stocktake"><thead><tr><th>Item</th><th>Recorded → counted</th><th>Correction</th><th>Minimum</th></tr></thead><tbody>
        @foreach($session->entries as $entry)
            <tr><td data-label="Item"><div class="cell-content"><a class="font-medium text-emerald-800" href="{{ route('items.show', $entry->item) }}">{{ $entry->item->name }}</a><p class="text-xs text-slate-500">{{ $entry->item->code }} · {{ $entry->item->unit_of_measure }}</p></div></td><td data-label="Recorded → counted"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($entry->observation->recorded_quantity) }} → {{ \App\QuantityFormatter::format($entry->observation->counted_quantity) }}</span></td><td data-label="Correction"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($entry->observation->difference) }}</span></td><td data-label="Minimum"><span class="cell-content">{{ $entry->observation->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($entry->observation->minimum_quantity) }}</span></td></tr>
        @endforeach
    </tbody></table></div>
</x-app-layout>
