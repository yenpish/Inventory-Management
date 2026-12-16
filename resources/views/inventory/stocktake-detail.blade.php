<x-app-layout :title="'Stocktake #'.$session->id" :back-url="route('stocktakes.index')" back-label="Stocktakes">
    @php
        $counted = $session->entries->count();
        $discrepancies = $session->entries->filter(fn ($entry) => $entry->observation->difference !== '0.0000')->count();
    @endphp
    <div class="mb-3 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0"><h2 class="font-semibold wrap-anywhere"><span class="hidden print:inline">Stocktake #{{ $session->id }}: </span><a class="hover:underline" href="{{ route('locations.show', $session->location) }}">{{ $session->location->name }}</a></h2><p class="mt-1 text-sm">{{ $counted }} {{ $counted === 1 ? 'item' : 'items' }} counted, {{ $discrepancies }} {{ $discrepancies === 1 ? 'discrepancy' : 'discrepancies' }}</p></div>
            <button class="button-secondary print:hidden" data-print>Print report</button>
        </div>
        <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div class="min-w-0"><dt class="text-xs text-slate-500">Completed</dt><dd class="mt-1">{{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i:s') }}</dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">Recorded by</dt><dd class="mt-1 wrap-anywhere">{{ $session->user->name }}</dd></div>
        </dl>
        @if($session->reason)<p class="mt-3 text-sm text-slate-600 wrap-anywhere"><span class="font-medium text-slate-700">Notes:</span> {{ $session->reason }}</p>@endif
    </div>
    <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table table-middle" aria-label="Completed stocktake"><thead><tr><th class="w-[40%]">Item</th><th class="numeric-cell w-[25%]">Recorded → counted</th><th class="numeric-cell w-[17%]">Correction</th><th class="numeric-cell w-[18%]">Minimum</th></tr></thead><tbody>
        @foreach($session->entries as $entry)
            <tr><td data-label="Item"><div class="cell-content"><a class="font-medium text-emerald-800" href="{{ route('items.show', $entry->item) }}">{{ $entry->item->name }}</a><p class="text-xs text-slate-500">{{ $entry->item->code }} ({{ $entry->item->unit_of_measure }})</p></div></td><td data-label="Recorded → counted" class="numeric-cell"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($entry->observation->recorded_quantity) }} → {{ \App\QuantityFormatter::format($entry->observation->counted_quantity) }}</span></td><td data-label="Correction" class="numeric-cell"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($entry->observation->difference) }}</span></td><td data-label="Minimum" class="numeric-cell"><span class="cell-content">{{ $entry->observation->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($entry->observation->minimum_quantity) }}</span></td></tr>
        @endforeach
    </tbody></table></div>
</x-app-layout>
