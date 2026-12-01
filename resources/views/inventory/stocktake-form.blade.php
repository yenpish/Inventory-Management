<x-app-layout title="Count stock" :back-url="route('stocktakes.index')" back-label="Stocktakes">
    <x-form-errors />
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2"><label class="w-full min-w-0 text-sm font-medium sm:w-80">Location <x-required-mark /><select name="location" class="form-control mt-1" required><option value="">Choose a location</option>@foreach($locations as $place)<option value="{{ $place->id }}" @selected($location?->id === $place->id)>{{ $place->name }}</option>@endforeach</select></label>@if($item)<input type="hidden" name="item" value="{{ $item->id }}">@endif<button class="button-secondary">Show items</button></form>
    @if($item)<p class="mb-3 text-sm font-medium">{{ $item->name }}</p>@endif
    @if($location)
        @if($balances->isEmpty())
            <x-empty-state title="No eligible stock positions" description="" />
        @else
            <form method="POST" action="{{ route('stocktakes.preview') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-sm text-slate-600">{{ $location->name }} · Leave uncounted items blank; enter 0 if none remain.</p>
                <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table" aria-label="Physical stocktake"><thead><tr><th>Item / unit</th><th>Recorded</th><th>Minimum</th><th>Physical count</th></tr></thead><tbody>
                    @foreach($balances as $balance)
                        <tr><td data-label="Item / unit"><div class="cell-content"><p class="font-medium">{{ $balance->item->name }}</p><p class="text-xs text-slate-500">{{ $balance->item->code }} · {{ $balance->item->unit_of_measure }}</p></div></td><td data-label="Recorded"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($balance->quantity) }}</span></td><td data-label="Minimum"><span class="cell-content">{{ $balance->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($balance->minimum_quantity) }}</span></td><td data-label="Physical count"><div class="cell-content"><label class="sr-only" for="count-{{ $balance->item_id }}">Physical count for {{ $balance->item->name }}</label><input id="count-{{ $balance->item_id }}" name="counts[{{ $balance->item_id }}]" value="{{ old('counts.'.$balance->item_id) }}" inputmode="decimal" maxlength="19" placeholder="Not counted" class="form-control max-w-48"></div></td></tr>
                    @endforeach
                </tbody></table></div>
                <x-record-input name="reason" label="Count reason" placeholder="e.g. Monthly storeroom check" required />
                <div class="flex flex-wrap gap-2"><button class="button-primary">Review count</button><a class="button-secondary" href="{{ route('stocktakes.index') }}">Cancel</a></div>
            </form>
        @endif
    @endif
    <a class="page-back mt-3" href="{{ route('counts.create', ['location' => $location?->id, 'item' => $item?->id]) }}">Count an unlisted item or change a minimum</a>
</x-app-layout>
