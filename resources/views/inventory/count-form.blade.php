@php
    $input = [];
    foreach (['item_id' => $draft['item_id'] ?? request('item'), 'location_id' => $draft['location_id'] ?? request('location')] as $field => $default) {
        $value = old($field, $default);
        $input[$field] = is_scalar($value) ? (string) $value : '';
    }
    $selectedItem = $items->first(fn (\App\Models\Item $item): bool => (string) $item->id === $input['item_id']);
    $hasLocation = $locations->contains(fn (\App\Models\Location $location): bool => (string) $location->id === $input['location_id']);
@endphp
<x-app-layout title="Count one item" :back-url="route('stocktakes.create', ['location' => $input['location_id'] ?: null])" back-label="Count stock">
    <div class="mx-auto w-full max-w-3xl">
        <form method="POST" action="{{ $preview ? route('counts.store') : route('counts.preview') }}" @unless($preview) data-stock-form data-stock-label="Recorded" data-availability="{{ json_encode($availability) }}" data-minimums="{{ json_encode($minimums) }}" @endunless class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <x-form-errors />
            @if($preview)
                <input type="hidden" name="submission_key" value="{{ $data['submission_key'] }}">
                <input type="hidden" name="item_id" value="{{ $item->id }}">
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <input type="hidden" name="expected_quantity" value="{{ $preview['recorded_quantity'] }}">
                <input type="hidden" name="counted_quantity" value="{{ $preview['counted_quantity'] }}">
                <input type="hidden" name="minimum_quantity" value="{{ $preview['minimum_quantity'] }}">
                <input type="hidden" name="reason" value="{{ $data['reason'] }}">
                <p class="text-sm font-medium wrap-anywhere">{{ $item->name }} ({{ $location->name }})</p>
                <dl class="grid grid-cols-3 gap-3 rounded-lg bg-slate-50 p-3 text-sm">
                    @foreach(['recorded_quantity' => 'Recorded', 'counted_quantity' => 'Counted', 'difference' => 'Correction'] as $field => $label)
                        <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 font-mono wrap-anywhere">{{ \App\QuantityFormatter::format($preview[$field]) }}</dd></div>
                    @endforeach
                </dl>
                <p class="text-xs text-slate-500">Unit: {{ $item->unit_of_measure }}. Minimum: {{ $preview['minimum_quantity'] === null ? 'Not set' : \App\QuantityFormatter::format($preview['minimum_quantity']) }}</p>
                <p class="text-sm wrap-anywhere">{{ $data['reason'] }}</p>
                <button class="button-primary">Confirm count</button>
                <button class="button-secondary" formaction="{{ route('counts.edit') }}" name="edit_token" value="{{ $editToken }}" formnovalidate>Edit counts</button>
            @else
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label for="item_id" class="block text-sm font-medium">Stock item <x-required-mark /></label><select class="form-control mt-1" id="item_id" name="item_id" required><option value="">Choose an item</option>@foreach($items as $item)<option value="{{ $item->id }}" data-unit="{{ $item->unit_of_measure }}" @selected($input['item_id'] === (string)$item->id)>{{ $item->code }} ({{ $item->name }}, {{ $item->unit_of_measure }})</option>@endforeach</select></div>
                    <div><label for="location_id" class="block text-sm font-medium">Location <x-required-mark /></label><select class="form-control mt-1" id="location_id" name="location_id" required><option value="">Choose a location</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected($input['location_id'] === (string)$location->id)>{{ $location->name }} ({{ $location->code }})</option>@endforeach</select></div>
                    <output data-stock-available aria-live="polite" class="text-xs font-medium text-slate-600 sm:col-span-2" title="Checked again on confirmation.">Recorded: {{ $selectedItem && $hasLocation ? ($availability[$input['item_id'].':'.$input['location_id']] ?? '0').' '.$selectedItem->unit_of_measure : 'choose an item and location.' }}</output>
                    <x-record-input name="counted_quantity" :value="$draft['counted_quantity'] ?? ''" label="Physically counted" inputmode="decimal" placeholder="e.g. 8.25" hint="Zero is allowed. Up to 4 decimal places." required />
                    <x-record-input name="minimum_quantity" label="Minimum stock" :value="$draft['minimum_quantity'] ?? $minimums[$input['item_id'].':'.$input['location_id']] ?? ''" data-keep-value="{{ session()->hasOldInput('minimum_quantity') || $draft !== [] ? 'true' : 'false' }}" inputmode="decimal" hint="For this item/location. Blank removes the minimum." />
                    <div class="sm:col-span-2"><x-record-input name="reason" label="Count reason" :value="$draft['reason'] ?? ''" placeholder="e.g. Weekly cupboard count" required /></div>
                </div>
                @if($items->isEmpty() || $locations->isEmpty())<p class="text-sm text-amber-700">Add an active stock item and location first.</p><a class="text-sm text-emerald-700 underline" href="{{ route('catalog.create', ['kind' => 'items']) }}">Add item</a> <a class="text-sm text-emerald-700 underline" href="{{ route('catalog.create', ['kind' => 'locations']) }}">Add location</a>@endif
                <button class="button-primary disabled:opacity-50" @disabled($items->isEmpty() || $locations->isEmpty())>Review count</button>
            @endif
            <a href="{{ route('stocktakes.index') }}" class="button-secondary">Cancel</a>
        </form>
    </div>
</x-app-layout>
