<x-app-layout title="Stock minimum" :back-url="route('balances.index', $returnFilters)" back-label="Current Stock">
    <div class="mx-auto w-full max-w-2xl">
        <x-form-errors />
        @if($token)
            <form action="{{ route('minimums.update') }}" method="POST" data-submit-once class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                @csrf
                @method('PUT')
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0"><p class="text-xs text-slate-500">Stock item</p><p class="mt-1 font-medium wrap-anywhere">{{ $item->code }} — {{ $item->name }}</p></div>
                    <div class="min-w-0"><p class="text-xs text-slate-500">Location</p><p class="mt-1 font-medium wrap-anywhere">{{ $location->code }} — {{ $location->name }}</p></div>
                </div>
                <p class="text-sm text-slate-600">Recorded: <span class="font-mono font-semibold">{{ $balance ? \App\QuantityFormatter::format($balance->quantity) : '0' }}</span> {{ $item->unit_of_measure }}</p>
                @if(!$balance)<p class="text-xs text-slate-500">Creates a stock position at 0, without a count or transaction.</p>@endif
                <x-record-input name="minimum_quantity" label="Minimum quantity" :value="$balance?->minimum_quantity === null ? '' : \App\QuantityFormatter::format($balance->minimum_quantity)" inputmode="decimal" maxlength="19" :hint="'In '.$item->unit_of_measure.'. Up to 4 decimal places.'.($balance ? ' Blank removes the minimum.' : '')" :required="!$balance" />
                @if($errors->has('minimum_quantity') && $balance)<p class="text-xs text-slate-500">Current minimum: {{ $balance->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($balance->minimum_quantity) }}</p>@endif
                <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"><button class="button-primary">Save minimum</button><a class="button-secondary" href="{{ route('balances.index', $returnFilters) }}">Cancel</a></div>
            </form>
        @else
            <form action="{{ route('minimums.edit') }}" method="GET" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="block text-sm font-medium" for="item">Stock item <x-required-mark /></label><select id="item" name="item" required class="form-control mt-1"><option value="">Choose an item</option>@foreach($items as $option)<option value="{{ $option->id }}" @selected($item?->id === $option->id)>{{ $option->code }} — {{ $option->name }} ({{ $option->unit_of_measure }})</option>@endforeach</select></div>
                    <div><label class="block text-sm font-medium" for="location">Location <x-required-mark /></label><select id="location" name="location" required class="form-control mt-1"><option value="">Choose a location</option>@foreach($locations as $option)<option value="{{ $option->id }}" @selected($location?->id === $option->id)>{{ $option->code }} — {{ $option->name }}</option>@endforeach</select></div>
                </div>
                @if($items->isEmpty() || $locations->isEmpty())<p class="text-sm text-slate-600">Add an active stock item and location first.</p><div class="flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('catalog.create', ['kind' => 'items']) }}">Add item</a><a class="button-secondary" href="{{ route('catalog.create', ['kind' => 'locations']) }}">Add location</a></div>@endif
                <div class="flex flex-wrap gap-2"><button class="button-primary disabled:opacity-50" @disabled($items->isEmpty() || $locations->isEmpty())>Show stock position</button><a class="button-secondary" href="{{ route('balances.index', $returnFilters) }}">Cancel</a></div>
            </form>
        @endif
    </div>
</x-app-layout>
