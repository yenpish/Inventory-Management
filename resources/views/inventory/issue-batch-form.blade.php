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
                        <option value="{{ $option->id }}" @selected($draft['location_id'] === $option->id)>{{ $option->name }} ({{ $option->code }})</option>
                    @endforeach
                </select>
            </div>
            <button data-issue-load class="button-secondary">Show items</button>
            @unless($location)<a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a>@endunless
        </form>
        <dialog data-issue-location-confirm aria-labelledby="change-location-title" aria-describedby="change-location-description" class="m-auto w-96 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-4 text-slate-800 shadow-lg backdrop:bg-slate-950/40">
            <h2 id="change-location-title" class="text-sm font-semibold">Change source location?</h2>
            <p id="change-location-description" class="mt-2 text-sm text-slate-600">Selected items, quantities, reference and notes will be cleared.</p>
            <form method="dialog" class="mt-4 flex flex-wrap justify-end gap-2"><button value="cancel" class="button-secondary" autofocus>Cancel</button><button value="change" class="button-primary">Change location</button></form>
        </dialog>
        @if($location)
            <form method="POST" action="{{ route('issue-batches.preview') }}" data-submit-once data-issue-batch data-items="{{ json_encode($balances->map(fn ($balance) => ['id' => (string) $balance->item_id, 'name' => $balance->item->name, 'code' => $balance->item->code, 'unit' => $balance->item->unit_of_measure, 'available' => $balance->quantity])->all()) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                @csrf
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="location_id" value="{{ $location->id }}">
                <p class="text-sm font-medium wrap-anywhere">{{ $location->name }}</p>
                @if($balances->isNotEmpty())
                    <div data-issue-selector hidden>
                        <label for="issue-search" class="block text-sm font-medium">Add stock items</label>
                        <input id="issue-search" type="search" data-issue-search class="form-control mt-1" placeholder="Search by item code or name" aria-controls="issue-results" aria-describedby="issue-results-status" autocomplete="off">
                        <ul id="issue-results" data-issue-results aria-label="Available stock items" class="mt-2 max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-1"></ul>
                        <p id="issue-results-status" data-issue-status role="status" class="mt-1 text-xs text-slate-600" hidden></p>
                        <div data-issue-pagination hidden><nav aria-label="Stock item results" class="mt-2 flex flex-wrap items-center gap-2"><button type="button" data-issue-previous class="button-secondary disabled:opacity-45">Previous</button><span data-issue-page role="status" class="text-xs text-slate-500"></span><button type="button" data-issue-next class="button-secondary disabled:opacity-45">Next</button></nav></div>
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
                        <x-stock-issue-row :item="$item" :available="$available" :item-id="$row['item_id']" :quantity="$row['quantity']" :index="$index" :errors="$errors" />
                    @endforeach
                </div>
                <p data-issue-empty class="text-sm text-slate-500" @if(count($draft['rows'])) hidden @endif>Add items to issue from this location.</p>
                <template data-issue-template><x-stock-issue-row /></template>
                <p class="text-xs text-slate-500">Up to 4 decimal places. Quantities are checked again on confirmation.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-record-input name="reference" label="Reference" :value="$draft['reference'] ?? ''" placeholder="e.g. REQ-2026-014" />
                    <div class="min-w-0"><label for="reason" class="block text-sm font-medium">Reason or notes <span class="font-normal text-slate-500">(optional)</span></label><textarea id="reason" name="reason" rows="2" maxlength="5000" class="form-control mt-1">{{ $draft['reason'] ?? '' }}</textarea></div>
                </div>
                <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"><button data-issue-review class="button-primary">Review issue</button><a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a></div>
                <noscript><p class="text-sm text-amber-800">Enable JavaScript to select items, or use <a class="underline" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">single-item Issue</a>.</p></noscript>
                @else
                    <a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $draft['location_id']]) }}">Cancel</a>
                @endif
            </form>
        @elseif($draft['rows'])
            <p class="text-sm text-red-700">The source location is unavailable. Choose an active location to start again.</p>
            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm"><p>Reference: {{ $draft['reference'] ?: 'None' }}</p><p class="mt-1">Notes: {{ $draft['reason'] ?: 'None' }}</p><ul class="mt-2 space-y-1">@foreach($draft['rows'] as $row)<li class="wrap-anywhere">{{ $selectedItems->get($row['item_id'])?->name ?? 'Unavailable item' }}: {{ $row['quantity'] }}</li>@endforeach</ul></div>
        @endif
    </div>
</x-app-layout>
