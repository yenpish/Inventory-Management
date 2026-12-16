<x-app-layout title="Dashboard">
    <div class="mb-4 grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white p-2 xl:grid-cols-4">
        @foreach([
            ['Stock positions below minimum', $queues['low'], route('balances.index', ['balance' => 'low', 'operational' => 1]), 'amber'],
            ['Never physically counted', $queues['uncounted'], route('balances.index', ['count_status' => 'never', 'operational' => 1]), 'slate'],
            ['Under maintenance', $queues['maintenance'], route('equipment.index', ['status' => 'maintenance']), 'amber'],
            ['Available spares', $queues['spares'], route('equipment.index', ['status' => 'available', 'operational' => 1]), 'emerald'],
        ] as [$label, $count, $url, $tone])
            <a class="min-w-0 space-y-1 rounded-lg p-2 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-emerald-700" href="{{ $url }}"><h2 class="text-xs font-medium text-slate-600">{{ $label }}</h2><p class="text-lg font-semibold {{ $tone === 'amber' && $count > 0 ? 'text-amber-800' : 'text-slate-950' }}">{{ $label === 'Stock positions below minimum' && $minimumPositionCount === 0 ? 'Not configured' : $count }}</p></a>
        @endforeach
    </div>
    @if($minimumPositionCount === 0)<div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-slate-500"><p>No minimum levels configured.</p>@can('manage-inventory')<a class="button-secondary" href="{{ route('minimums.edit') }}">Configure minimums</a>@else<a class="button-secondary" href="{{ route('balances.index') }}">View stock positions</a>@endcan</div>@elseif($queues['low'] === 0)<p class="mb-4 text-sm text-slate-500">No stock below minimum. <a class="font-medium text-emerald-800 hover:underline" href="{{ route('balances.index', ['balance' => 'low']) }}">View restock watchlist</a></p>@endif
    <div class="grid items-start gap-4 xl:grid-cols-2">
        @foreach(['low' => ['Restock watchlist', $lowPositions], 'uncounted' => ['Stock to check', $uncountedPositions]] as $kind => [$title, $positions])
            @if($positions->isNotEmpty())
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold">{{ $title }}</h2><ul class="divide-y divide-slate-100 px-4">
                @foreach($positions as $position)
                    <li class="flex min-w-0 items-start justify-between gap-3 py-3"><div class="min-w-0"><a class="text-sm font-medium text-emerald-800 hover:underline wrap-anywhere" href="{{ route('items.show', $position->item) }}">{{ $position->item->name }}</a><a class="mt-1 block text-xs text-slate-500 hover:underline" href="{{ route('locations.show', $position->location) }}">{{ $position->location->name }}</a></div><div class="text-right text-sm"><p class="font-mono">{{ \App\QuantityFormatter::format($position->quantity) }}</p><p class="text-xs text-slate-500">{{ $position->item->unit_of_measure }}</p>@if($kind === 'low')<p class="mt-1 text-xs text-amber-800">Min {{ \App\QuantityFormatter::format($position->minimum_quantity) }}, need {{ $position->shortage() }}</p>@endif</div></li>
                @endforeach
            </ul>@if($kind === 'low')<a class="block border-t border-slate-100 px-4 py-2 text-xs font-medium text-emerald-800 hover:underline" href="{{ route('balances.index', ['balance' => 'low']) }}">View restock watchlist</a>@endif</section>
            @endif
        @endforeach
        @foreach(['maintenance' => ['Equipment under maintenance', $maintenanceUnits], 'spares' => ['Available spare equipment', $spareUnits]] as $kind => [$title, $units])
            @if($units->isNotEmpty())
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold">{{ $title }}</h2><ul class="divide-y divide-slate-100 px-4">
                @foreach($units as $unit)
                    <li class="flex min-w-0 flex-wrap items-start justify-between gap-2 py-3"><div class="min-w-0"><a class="font-mono text-sm font-medium text-emerald-800 hover:underline wrap-anywhere" href="{{ route('equipment.show', $unit) }}">{{ $unit->asset_tag }}</a><p class="mt-1 text-xs text-slate-500">{{ $unit->item->name }}</p></div><p class="text-xs text-slate-500">{{ $unit->location->name }}</p></li>
                @endforeach
            </ul></section>
            @endif
        @endforeach
        @if($recentStocktakes->isNotEmpty())
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent stocktakes</h2><a class="text-xs text-emerald-800" href="{{ route('stocktakes.index') }}">View all</a></div><ul class="divide-y divide-slate-100 px-4">
            @foreach($recentStocktakes as $session)<li class="py-3"><a class="text-sm font-medium text-emerald-800" href="{{ route('stocktakes.show', $session) }}">Stocktake #{{ $session->id }} ({{ $session->location->name }})</a><p class="mt-1 text-xs text-slate-500">{{ $session->entries_count }} counted by {{ $session->user->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M, H:i') }}</p></li>@endforeach
        </ul></section>
        @endif
        @if($recentReplacements->isNotEmpty())
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent replacements</h2><a class="text-xs text-emerald-800" href="{{ route('replacements.index') }}">View all</a></div><ul class="divide-y divide-slate-100 px-4">
            @foreach($recentReplacements as $replacement)<li class="py-3"><a class="text-sm font-medium text-emerald-800" href="{{ route('replacements.show', $replacement) }}">{{ $replacement->faultyEquipment->asset_tag }} → {{ $replacement->spareEquipment->asset_tag }}</a><p class="mt-1 text-xs text-slate-500">{{ $replacement->returnedAssignment->recipient_name }}</p><p class="mt-1 text-xs text-slate-500">{{ $replacement->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M, H:i') }}</p></li>@endforeach
        </ul></section>
        @endif
        @if($recentMovements->isNotEmpty())
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white xl:col-span-2"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent transactions</h2><a class="text-xs text-emerald-800" href="{{ route('movements.index') }}">Stock History</a></div><div class="table-viewport"><x-movement-table :movements="$recentMovements" :compact="true" /></div></section>
        @endif
    </div>
    <nav aria-label="Activity history" class="mt-4 flex flex-wrap items-center gap-2"><span class="text-xs text-slate-500">History</span><a class="button-secondary" href="{{ route('stocktakes.index') }}">Stocktakes</a><a class="button-secondary" href="{{ route('replacements.index') }}">Replacements</a><a class="button-secondary" href="{{ route('movements.index') }}">Stock History</a></nav>
    @if($recentStocktakes->isEmpty() && $recentReplacements->isEmpty() && $recentMovements->isEmpty())<p class="mt-3 text-sm text-slate-500">No recent activity.</p>@endif
</x-app-layout>
