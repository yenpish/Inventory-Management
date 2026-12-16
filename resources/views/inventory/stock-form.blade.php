<x-app-layout :title="match($operation) { 'receive' => 'Receive Stock', 'issue' => 'Issue Stock', default => 'Stock correction' }">
    @php
        $input = [];
        foreach (['submission_key' => $submissionKey, 'item_id' => request('item'), 'location_id' => request('location'), 'quantity' => '', 'reason' => ''] as $field => $default) {
            $value = old($field, $default);
            $input[$field] = is_scalar($value) ? (string) $value : '';
        }
        $selectedItem = $items->first(fn (\App\Models\Item $item): bool => (string) $item->id === $input['item_id']);
        $hasLocation = $locations->contains(fn (\App\Models\Location $location): bool => (string) $location->id === $input['location_id']);
    @endphp
    <div class="mx-auto w-full max-w-3xl">
        @if(in_array($operation, ['receive', 'issue'], true))
            <div class="mb-3 flex justify-end"><a class="button-secondary" href="{{ $operation === 'receive' ? route('bulk-receipts.create') : route('issue-batches.create', ['location' => $input['location_id'] ?: null]) }}">{{ $operation === 'receive' ? 'Bulk receive' : 'Issue multiple items' }}</a></div>
        @endif
        <form data-submit-once data-stock-form data-availability="{{ json_encode($availability) }}" method="POST" action="{{ route('stock.store', ['operation' => $operation]) }}"
            class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $input['submission_key'] }}">
            <x-form-errors />
            @if($items->isEmpty() || $locations->isEmpty())
                <div role="status" class="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    <p>An active stock item and location are needed.</p>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        @if($items->isEmpty())
                            <a class="font-medium underline" href="{{ route('catalog.create', ['kind' => 'items']) }}">Add stock item</a>
                        @endif
                        @if($locations->isEmpty())
                            <a class="font-medium underline" href="{{ route('catalog.create', ['kind' => 'locations']) }}">Add location</a>
                        @endif
                    </div>
                </div>
            @endif
            <div class="grid items-start gap-x-5 gap-y-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <label for="item_id" class="block text-sm font-medium">Stock item <x-required-mark /></label>
                    <select id="item_id" name="item_id" required class="form-control mt-1" @if($errors->has('item_id')) aria-invalid="true" @endif>
                        <option value="">Choose an item</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}" data-unit="{{ $item->unit_of_measure }}" @selected($input['item_id'] === (string) $item->id)>{{ $item->code }} ({{ $item->name }}, {{ $item->unit_of_measure }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="location_id" class="block text-sm font-medium">Location <x-required-mark /></label>
                    <select id="location_id" name="location_id" required class="form-control mt-1" @if($errors->has('location_id')) aria-invalid="true" @endif>
                        <option value="">Choose a location</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected($input['location_id'] === (string) $location->id)>{{ $location->name }} ({{ $location->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-2 border-y border-slate-100 py-2 text-xs sm:col-span-2">
                    <output data-stock-available aria-live="polite" title="Checked again on save." class="font-medium break-words">Available: {{ $selectedItem && $hasLocation ? ($availability[$input['item_id'].':'.$input['location_id']] ?? '0').' '.$selectedItem->unit_of_measure : 'choose an item and location.' }}</output>
                    <noscript><span>Check Current Stock before issuing.</span></noscript>
                </div>
                <div class="min-w-0">
                    <label for="quantity" class="block text-sm font-medium">{{ $operation === 'adjust' ? 'Quantity change' : 'Quantity' }} <x-required-mark /></label>
                    <input id="quantity" name="quantity" type="text" inputmode="decimal" required maxlength="{{ $operation === 'adjust' ? 20 : 19 }}" value="{{ $input['quantity'] }}" placeholder="{{ $operation === 'adjust' ? 'e.g. -2.25' : 'e.g. 2.25' }}" aria-describedby="quantity-help" @if($errors->has('quantity')) aria-invalid="true" @endif class="form-control mt-1">
                    <p id="quantity-help" class="mt-1 text-xs leading-relaxed text-slate-500">{{ $operation === 'adjust' ? 'Positive adds; negative removes. Explain the correction below.' : 'Up to 4 decimal places.' }}</p>
                </div>
                <x-record-input name="reference" label="Reference" placeholder="e.g. PO-2026-014" hint="Delivery or request number." />
            </div>
            <div>
                <label for="reason" class="block text-sm font-medium">{{ $operation === 'adjust' ? 'Correction reason' : 'Reason or notes' }} @if($operation === 'adjust')<x-required-mark />@else<span class="font-normal text-slate-500">(optional)</span>@endif</label>
                <textarea id="reason" name="reason" rows="2" maxlength="5000" @required($operation === 'adjust') class="form-control mt-1">{{ $input['reason'] }}</textarea>
            </div>
            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-4">

                <div class="flex flex-wrap gap-3">
                    <button class="button-primary disabled:opacity-50" @disabled($items->isEmpty() || $locations->isEmpty())>{{ match($operation) { 'receive' => 'Receive stock', 'issue' => 'Issue stock', default => 'Record correction' } }}</button>
                    <a href="{{ route('balances.index') }}" class="button-secondary">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
