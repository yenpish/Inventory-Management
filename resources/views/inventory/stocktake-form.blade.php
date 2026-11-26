<x-app-layout title="Start stocktake">
    <x-form-errors />
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2"><label class="min-w-0 text-sm font-medium">Location <x-required-mark /><select name="location" class="form-control mt-1" required><option value="">Choose a location</option>@foreach($locations as $place)<option value="{{ $place->id }}" @selected($location?->id === $place->id)>{{ $place->name }}</option>@endforeach</select></label><button class="button-secondary">Load stock positions</button></form>
    @if($location)
        @if($balances->isEmpty())
            <x-empty-state title="No eligible stock positions" description="Receive stock at this location before starting a stocktake." />
        @else
            <form method="POST" action="{{ route('stocktakes.preview') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-sm text-slate-600">{{ $location->name }} · Leave uncounted items blank. Enter 0 only when none remain. Minimums stay unchanged.</p>
                <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table" aria-label="Physical stocktake"><thead><tr><th>Item / unit</th><th>Recorded</th><th>Minimum</th><th>Physical count</th></tr></thead><tbody>
                    @foreach($balances as $balance)
                        <tr><td data-label="Item / unit"><div class="cell-content"><p class="font-medium">{{ $balance->item->name }}</p><p class="text-xs text-slate-500">{{ $balance->item->code }} · {{ $balance->item->unit_of_measure }}</p></div></td><td data-label="Recorded"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($balance->quantity) }}</span></td><td data-label="Minimum"><span class="cell-content">{{ $balance->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($balance->minimum_quantity) }}</span></td><td data-label="Physical count"><div class="cell-content"><label class="sr-only" for="count-{{ $balance->item_id }}">Physical count for {{ $balance->item->name }}</label><input id="count-{{ $balance->item_id }}" name="counts[{{ $balance->item_id }}]" value="{{ old('counts.'.$balance->item_id) }}" inputmode="decimal" maxlength="19" placeholder="Not counted" class="form-control max-w-48"></div></td></tr>
                    @endforeach
                </tbody></table></div>
                <x-record-input name="reason" label="Stocktake reason" placeholder="e.g. Monthly storeroom check" required />
                <button class="button-primary">Review stocktake</button>
            </form>
        @endif
    @endif
</x-app-layout>
