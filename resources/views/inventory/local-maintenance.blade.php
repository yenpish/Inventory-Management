<x-app-layout title="Local maintenance">
    <div class="mx-auto max-w-4xl space-y-4">
        <x-form-errors />
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">
            Local development only · <strong>{{ $identity['database'] }}</strong> · {{ $identity['host'] }}:{{ $identity['port'] }}
        </div>
        @if(!$enabled)
            <section class="space-y-2 rounded-xl border border-slate-200 bg-white p-4 text-sm">
                <h2 class="font-semibold">Maintenance is disabled</h2>
                <p>For fictional local data only. Set <code class="wrap-anywhere">INVENTORY_LOCAL_MAINTENANCE=true</code> in your local environment, then run:</p>
                <code class="block wrap-anywhere">php artisan app:enable-local-maintenance</code>
                <p class="text-slate-600">Type the database name in the terminal. Access expires after eight hours. This does not delete records.</p>
            </section>
        @elseif($plan)
            <section class="space-y-3 rounded-xl border border-red-200 bg-white p-4">
                <h2 class="font-semibold">Review deletion scope</h2>
                <p class="text-sm text-red-800">{{ $plan['kind'] === null ? 'Clear all inventory data.' : 'Delete permanently with related data.' }} All listed history will be erased. This cannot be undone in the application.</p>
                <p class="text-sm text-slate-600">Accounts, schema, migrations and completed-operation replay protection stay intact.</p>
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 text-sm">
                    @foreach($plan['counts'] as $table => $count)
                        @if($count)<dt>{{ \App\InventoryPurger::LABELS[$table] }}</dt><dd class="text-right font-mono">{{ $count }}</dd>@endif
                    @endforeach
                </dl>
                @foreach($plan['records'] as $table => $records)
                    @if($records)
                        <details class="text-sm" open><summary class="cursor-pointer font-medium">{{ \App\InventoryPurger::LABELS[$table] }} to delete ({{ count($records) }})</summary>
                            <ul class="mt-1 list-inside list-disc wrap-anywhere text-slate-600">@foreach($records as $record)<li>{{ $record['name'] }} <span class="text-xs">#{{ $record['id'] }}</span></li>@endforeach</ul>
                        </details>
                    @endif
                @endforeach
                @if($plan['counterparts'])
                    <p class="text-sm text-amber-950">Replacement links removed; these other units and their custody remain: {{ implode(', ', $plan['counterparts']) }}.</p>
                @endif
                @if($plan['reset_items'])
                    <div class="text-sm text-red-800"><p class="font-semibold">Stock history reset across all locations</p><p>These item definitions remain, but all their balances, transfers, counts and movements are removed:</p><ul class="list-inside list-disc wrap-anywhere">@foreach($plan['reset_items'] as $item)<li>{{ $item->code }} — {{ $item->name }}</li>@endforeach</ul></div>
                @endif
                @if($plan['retained_sessions'])
                    <ul class="text-sm text-slate-600">@foreach($plan['retained_sessions'] as $session)<li>Stocktake #{{ $session['id'] }} remains with {{ $session['remaining_lines'] }} {{ $session['remaining_lines'] === 1 ? 'line' : 'lines' }}. Totals reflect surviving lines.</li>@endforeach</ul>
                @endif
                <details class="text-sm"><summary class="cursor-pointer text-slate-600">Technical scope and affected stock positions</summary><pre class="mt-2 max-h-64 overflow-auto rounded bg-slate-50 p-2 text-xs whitespace-pre-wrap break-all">{{ json_encode(['counts' => $plan['counts'], 'positions' => $plan['positions']], JSON_PRETTY_PRINT) }}</pre></details>
                <form method="POST" action="{{ route('local-maintenance.export') }}">
                    @csrf<input type="hidden" name="token" value="{{ $token }}">
                    <button class="button-secondary">Download affected data</button>
                    <p class="mt-1 text-xs text-slate-500">Data-only JSON; no accounts or credentials. Keep it privately. Restoration requires developer assistance.</p>
                </form>
                <form method="POST" action="{{ route('local-maintenance.store') }}" class="space-y-3 border-t border-slate-100 pt-3" data-submit-once>
                    @csrf<input type="hidden" name="token" value="{{ $token }}">
                    <x-record-input name="confirmation" :label="'Type '.($plan['kind'] === null ? $identity['database'] : 'PURGE '.$identity['database'])" required autocomplete="off" />
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="history" value="1" required class="mt-1 shrink-0"><span>I accept permanent removal of all listed operational history and have saved any backup I need.</span></label>
                    <div class="flex flex-wrap gap-2"><button class="button-danger">{{ $plan['kind'] === null ? 'Clear all inventory data' : 'Delete permanently with related data' }}</button><a href="{{ route('local-maintenance.index') }}" class="button-secondary">Cancel</a></div>
                </form>
            </section>
        @else
            <div class="grid items-start gap-3 sm:grid-cols-2">
                <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                    <h2 class="font-semibold">Delete selected records</h2>
                    <p class="text-sm text-slate-600">Select records in a listing, choose Delete, then review “Delete permanently with related data”.</p>
                    <div class="flex flex-wrap gap-2">@foreach(['categories' => 'Categories', 'items' => 'Items', 'locations' => 'Locations', 'equipment' => 'Equipment'] as $kind => $label)<a class="button-secondary" href="{{ route($kind.'.index') }}">{{ $label }}</a>@endforeach</div>
                </section>
                <section class="space-y-3 rounded-xl border border-red-200 bg-white p-4">
                    <h2 class="font-semibold">Clear all inventory data</h2>
                    <p class="text-sm text-slate-600">Remove all catalogue records, equipment and operational history from {{ $identity['database'] }}. Keep accounts and tables.</p>
                    <form method="POST" action="{{ route('local-maintenance.preview') }}">@csrf<input type="hidden" name="action" value="clear"><button class="button-danger">Review deletion scope</button></form>
                </section>
            </div>
            <p class="text-xs text-slate-500">Enablement expires after eight hours. Disable the environment flag or remove the private grant to turn maintenance off. Stop CLI jobs and external database writers before cleanup.</p>
        @endif
    </div>
</x-app-layout>
