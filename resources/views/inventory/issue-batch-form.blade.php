<x-app-layout title="Issue multiple items" :back-url="route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']])" back-label="Issue Stock">
    <div class="mx-auto w-full max-w-4xl space-y-3">
        <x-form-errors :errors="$errors" />
        @if($failed)<p role="alert" class="text-sm font-medium text-red-700">Nothing was issued. Check the updated stock and review again.</p>@endif
        <form method="GET" action="{{ route('issue-batches.create') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
            <div class="min-w-0 flex-1">
                <label for="source-location" class="block text-sm font-medium">Source location <x-required-mark /></label>
                <select id="source-location" name="location" required data-issue-location class="form-control mt-1">
                    <option value="">Choose a location</option>
                    @foreach($locations as $option)
                        <option value="{{ $option->id }}" @selected($draft['location_id'] === $option->id)>{{ $option->code }} — {{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button-secondary">Show items</button>
            @unless($location)<a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a>@endunless
        </form>
        @if($location)
            <form method="POST" action="{{ route('issue-batches.preview') }}" data-submit-once data-issue-batch data-items="{{ json_encode($balances->map(fn ($balance) => ['id' => (string) $balance->item_id, 'name' => $balance->item->name, 'code' => $balance->item->code, 'unit' => $balance->item->unit_of_measure, 'available' => $balance->quantity])->all()) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                @csrf
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-sm font-medium wrap-anywhere">{{ $location->name }}</p>
                @if($balances->isNotEmpty())
                    <div class="grid items-end gap-3 sm:grid-cols-[1fr_2fr_auto]">
                        <div class="min-w-0"><label for="issue-search" class="block text-sm font-medium">Find stock</label><input id="issue-search" type="search" data-issue-search class="form-control mt-1" placeholder="Item code or name"></div>
                        <div class="min-w-0"><label for="issue-item" class="block text-sm font-medium">Add item</label><select id="issue-item" data-issue-picker class="form-control mt-1"><option value="">Choose an item</option>@foreach($balances as $balance)<option value="{{ $balance->item_id }}">{{ $balance->item->code }} — {{ $balance->item->name }} · {{ \App\QuantityFormatter::format($balance->quantity) }} {{ $balance->item->unit_of_measure }}</option>@endforeach</select></div>
                        <button type="button" data-issue-add class="button-secondary">Add item</button>
                    </div>
                @else
                    <p class="text-sm text-slate-600">No stock available at this location. <a class="font-medium text-emerald-800 hover:underline" href="{{ route('stock.create', ['operation' => 'receive', 'location' => $location->id]) }}">Receive stock</a></p>
                @endif
                @if($balances->isNotEmpty() || count($draft['rows']))
                <div data-issue-rows class="space-y-2">
                    @foreach($draft['rows'] as $index => $row)
                        @php
                            $item = $selectedItems->get($row['item_id']);
                            $available = $balances->firstWhere('item_id', (int) $row['item_id'])?->quantity ?? '0.0000';
                        @endphp
                        <div data-issue-row data-item-id="{{ $row['item_id'] }}" data-available="{{ $available }}" class="grid items-start gap-3 border-t border-slate-100 pt-3 sm:grid-cols-[minmax(0,1fr)_9rem_auto]">
                            <input type="hidden" name="rows[{{ $index }}][item_id]" value="{{ $row['item_id'] }}">
                            <div class="min-w-0"><p data-issue-name class="text-sm font-medium wrap-anywhere">{{ $item?->name ?? 'Unavailable item' }}</p><p class="mt-1 text-xs text-slate-500 wrap-anywhere">{{ $item?->code }} · Available: {{ \App\QuantityFormatter::format($available) }} {{ $item?->unit_of_measure }}</p></div>
                            <div class="min-w-0"><label for="issue-quantity-{{ $index }}" class="block text-sm font-medium">Quantity <x-required-mark /></label><input id="issue-quantity-{{ $index }}" name="rows[{{ $index }}][quantity]" data-issue-quantity type="text" inputmode="decimal" required maxlength="19" value="{{ $row['quantity'] }}" aria-describedby="issue-feedback-{{ $index }}" @if($errors->has('rows.'.$index.'.quantity')) aria-invalid="true" @endif class="form-control mt-1"><div id="issue-feedback-{{ $index }}" class="mt-1 text-xs"><output data-issue-remaining aria-live="polite" class="block text-slate-500">Remaining: —</output>@error('rows.'.$index.'.quantity')<p class="mt-1 text-red-700">{{ $message }}</p>@enderror @error('rows.'.$index.'.item_id')<p class="mt-1 text-red-700">{{ $message }}</p>@enderror</div></div>
                            <button type="button" data-issue-remove class="button-secondary sm:mt-6" aria-label="Remove {{ $item?->name ?? 'item' }}">Remove</button>
                        </div>
                    @endforeach
                </div>
                <p data-issue-empty class="text-sm text-slate-500" @if(count($draft['rows'])) hidden @endif>Add items to issue from this location.</p>
                <p data-issue-status role="status" class="text-xs text-slate-600"></p>
                <p class="text-xs text-slate-500">Up to 4 decimal places. Quantities are checked again on confirmation.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-record-input name="reference" label="Reference" :value="$draft['reference'] ?? ''" placeholder="e.g. REQ-2026-014" />
                    <div class="min-w-0"><label for="reason" class="block text-sm font-medium">Reason or notes <span class="font-normal text-slate-500">(optional)</span></label><textarea id="reason" name="reason" rows="2" maxlength="5000" class="form-control mt-1">{{ $draft['reason'] ?? '' }}</textarea></div>
                </div>
                <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"><button data-issue-review class="button-primary">Review issue</button><a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a></div>
                <noscript><p class="text-sm text-amber-800">Enable JavaScript to add or remove items. Existing rows can still be reviewed.</p></noscript>
                @else
                    <a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a>
                @endif
            </form>
        @elseif($draft['rows'])
            <p class="text-sm text-red-700">The source location is unavailable. Choose an active location to start again.</p>
            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm"><p>{{ $draft['reference'] ?? '' }}</p><p class="mt-1">{{ $draft['reason'] ?? '' }}</p><ul class="mt-2 space-y-1">@foreach($draft['rows'] as $row)<li class="wrap-anywhere">{{ $selectedItems->get($row['item_id'])?->name ?? 'Unavailable item' }} · {{ $row['quantity'] }}</li>@endforeach</ul></div>
        @endif
    </div>
</x-app-layout>
