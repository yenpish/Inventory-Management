<x-app-layout title="Demo data controls">
    <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">Isolated demo workspace · inventory_demo. Destructive cleanup is unavailable in working Inventory.</div>
    <x-form-errors />
    @if($plan)
        @php
            $title = match($plan['action']) { 'clear' => 'Clear entire demo workspace', 'restore' => 'Restore sample demo', 'reset-items' => 'Delete demo items and their history', default => 'Delete demo equipment and its history' };
        @endphp
        <div class="mx-auto max-w-3xl space-y-4">
            <h2 class="text-lg font-semibold">{{ $title }}</h2>
            @if($plan['names'])
                <ul class="list-inside list-disc text-sm wrap-anywhere">@foreach($plan['names'] as $name)<li>{{ $name }}</li>@endforeach</ul>
            @endif
            @if($plan['action'] === 'restore')
                <p class="text-sm">Recreate the fictional stock, equipment and history described in the demo guide. Existing accounts are preserved.</p>
            @else
                <p class="text-sm text-red-800">The following demo records will be permanently removed. Both sides of selected items' transfers are included. Linked replacement records are also removed; unselected units and their custody stay unchanged. Accounts, schema and replay protection are preserved.</p>
                <dl class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white p-4 text-sm">
                    @foreach($plan['counts'] as $table => $count)
                        <dt>{{ ['equipment_replacements' => 'Linked replacement records', 'stocktakes' => 'Stocktake sessions', 'stocktake_entries' => 'Stocktake observations', 'equipment_submissions' => 'Equipment submission keys', 'equipment_assignments' => 'Assignments and returns', 'equipment_events' => 'Equipment activity', 'equipment' => 'Equipment registrations', 'stock_transfers' => 'Linked transfers', 'stock_counts' => 'Physical counts', 'stock_movements' => 'Stock movements', 'stock_balances' => 'Stock positions', 'items' => 'Items', 'item_categories' => 'Categories', 'locations' => 'Locations'][$table] }}</dt><dd class="text-right font-mono">{{ $count }}</dd>
                    @endforeach
                </dl>
            @endif
            @if($plan['action'] === 'restore' && array_sum($plan['counts']) > 0)
                <p role="alert" class="text-sm text-red-800">Clear the demo workspace before restoring the sample. Nothing has changed.</p>
            @else
                <form method="POST" action="{{ route('demo-data.store') }}" class="space-y-3" data-submit-once>
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <x-record-input name="confirmation" label="Type DEMO" placeholder="DEMO" required />
                    <button class="{{ $plan['action'] === 'restore' ? 'button-primary' : 'button-danger' }}">Confirm {{ strtolower($title) }}</button>
                </form>
            @endif
            <a href="{{ route('demo-data.index') }}" class="button-secondary">Cancel</a>
        </div>
    @else
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-semibold">Entire workspace</h2>
                <p class="text-sm text-slate-600">Start again without rebuilding tables or losing your login.</p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('demo-data.preview') }}">@csrf<input type="hidden" name="action" value="clear"><button class="button-danger">Clear demo data</button></form>
                    <form method="POST" action="{{ route('demo-data.preview') }}">@csrf<input type="hidden" name="action" value="restore"><button class="button-secondary">Restore sample demo</button></form>
                </div>
            </section>
            <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-semibold">Delete selected demo scenarios</h2>
                <p class="text-sm text-slate-600">Removes the selected records and their associated demo history. Other items and equipment stay unchanged.</p>
                @foreach(['reset-items' => ['Items', $items], 'reset-equipment' => ['Equipment', $equipment]] as $action => [$label, $records])
                    <form method="POST" action="{{ route('demo-data.preview') }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="action" value="{{ $action }}">
                        <fieldset><legend class="mb-2 text-sm font-medium">{{ $label }}</legend><div class="max-h-56 space-y-2 overflow-y-auto rounded-lg border border-slate-200 p-3">
                            @forelse($records as $record)
                                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ids[]" value="{{ $record->id }}" class="mt-1 size-4 shrink-0 accent-emerald-700"><span class="wrap-anywhere">{{ $record->asset_tag ?? $record->code.' — '.$record->name }}</span></label>
                            @empty
                                <p class="text-sm text-slate-500">No {{ strtolower($label) }}.</p>
                            @endforelse
                        </div></fieldset>
                        @if($records->isNotEmpty())<button class="button-danger">Review selected {{ strtolower($label) }}</button>@endif
                    </form>
                @endforeach
            </section>
        </div>
    @endif
</x-app-layout>
