<x-app-layout title="Count stock" :back-url="route('stocktakes.index')" back-label="Stocktakes">
    <x-form-errors />
    <form method="GET" action="{{ route('stocktakes.create') }}" class="mb-4 flex flex-wrap items-end gap-2" data-count-load data-loaded-location="{{ $location?->id ?? '' }}"><label class="w-full min-w-0 text-sm font-medium sm:w-80">Location to load <x-required-mark /><select name="location" class="form-control mt-1" data-count-location required><option value="">Choose a location</option>@foreach($locations as $place)<option value="{{ $place->id }}" @selected($location?->id === $place->id)>{{ $place->name }}</option>@endforeach</select></label>@if($item)<input type="hidden" name="item" value="{{ $item->id }}">@endif<button class="button-secondary">Show items</button></form>
    <dialog data-count-location-confirm aria-labelledby="count-reload-title" aria-describedby="count-reload-description" class="m-auto w-96 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-4 text-slate-800 shadow-lg backdrop:bg-slate-950/40">
        <h2 id="count-reload-title" class="text-sm font-semibold">Discard entered counts?</h2>
        <p id="count-reload-description" class="mt-2 text-sm text-slate-600 wrap-anywhere">Reload items for <span data-count-pending-location class="font-medium"></span>. Entered counts and the reason will be cleared.</p>
        <form method="dialog" class="mt-4 flex flex-wrap justify-end gap-2"><button value="cancel" class="button-secondary" autofocus>Cancel</button><button value="reload" class="button-primary">Reload items</button></form>
    </dialog>
    @if($item)<p class="mb-3 text-sm font-medium">{{ $item->name }}</p>@endif
    @if($location)
        @if($balances->isEmpty())
            <x-empty-state title="No eligible stock positions" description="" />
        @else
            <form method="POST" action="{{ route('stocktakes.preview') }}" class="space-y-4" data-count-worksheet>
                @csrf
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-sm text-slate-600 wrap-anywhere">Counting at <span class="font-medium">{{ $location->name }}</span>. Leave uncounted items blank. Enter 0 if none remain.</p>
                <div class="flex flex-wrap items-end gap-2" data-count-controls hidden><label class="w-full min-w-0 text-xs font-medium sm:w-auto sm:flex-1">Find item<input type="search" class="form-control mt-1" data-count-search></label><button type="button" class="button-secondary" data-count-previous>Previous</button><span class="text-xs text-slate-500" data-count-page role="status" aria-live="polite"></span><button type="button" class="button-secondary" data-count-next>Next</button></div>
                <input type="hidden" name="counts_payload" data-count-payload disabled>
                <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table table-middle" aria-label="Physical stocktake"><thead><tr><th class="w-[40%]">Item / unit</th><th class="numeric-cell w-[15%]">Recorded</th><th class="numeric-cell w-[15%]">Minimum</th><th class="numeric-cell w-[30%]">Physical count</th></tr></thead><tbody>
                    @foreach($balances as $balance)
                        @php($enteredCount = old('counts.'.$balance->item_id, $draft['counts'][$balance->item_id] ?? ''))
                        <tr data-count-row><td data-label="Item / unit"><div class="cell-content"><p class="font-medium">{{ $balance->item->name }}</p><p class="text-xs text-slate-500">{{ $balance->item->code }} ({{ $balance->item->unit_of_measure }})</p></div></td><td data-label="Recorded" class="numeric-cell"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($balance->quantity) }}</span></td><td data-label="Minimum" class="numeric-cell"><span class="cell-content">{{ $balance->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($balance->minimum_quantity) }}</span></td><td data-label="Physical count" class="numeric-cell"><div class="cell-content"><label class="sr-only" for="count-{{ $balance->item_id }}">Physical count for {{ $balance->item->name }}</label><input id="count-{{ $balance->item_id }}" name="counts[{{ $balance->item_id }}]" data-count-input data-item-id="{{ $balance->item_id }}" value="{{ is_scalar($enteredCount) ? $enteredCount : '' }}" inputmode="decimal" maxlength="19" placeholder="Not counted" class="form-control mx-auto max-w-48 text-center"></div></td></tr>
                    @endforeach
                </tbody></table></div>
                <x-record-input name="reason" label="Count reason" :value="$draft['reason'] ?? ''" placeholder="e.g. Monthly storeroom check" required />
                <div class="flex flex-wrap gap-2"><button class="button-primary">Review count</button><a class="button-secondary" href="{{ route('stocktakes.index') }}">Cancel</a></div>
            </form>
        @endif
    @endif
    <div class="mt-3 flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('counts.create', ['location' => $location?->id, 'item' => $item?->id]) }}">Count an unlisted item</a><a class="button-secondary" href="{{ route('minimums.edit', ['location' => $location?->id, 'item' => $item?->id]) }}">Set minimum</a></div>
</x-app-layout>
