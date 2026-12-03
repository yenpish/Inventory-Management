<x-app-layout title="Dashboard">
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        @foreach([
            ['Stock below minimum', $queues['low'], route('balances.index', ['balance' => 'low', 'operational' => 1]), 'amber'],
            ['Never physically counted', $queues['uncounted'], route('balances.index', ['count_status' => 'never', 'operational' => 1]), 'slate'],
            ['Under maintenance', $queues['maintenance'], route('equipment.index', ['status' => 'maintenance']), 'amber'],
            ['Available spares', $queues['spares'], route('equipment.index', ['status' => 'available', 'operational' => 1]), 'emerald'],
        ] as [$label, $count, $url, $tone])
            <a class="block min-w-0 rounded-xl border border-slate-200 bg-white p-4 hover:border-emerald-500 focus-visible:outline-2 focus-visible:outline-emerald-700" href="{{ $url }}"><h2 class="text-sm font-medium text-slate-600">{{ $label }}</h2><p class="mt-2 text-2xl font-semibold {{ $tone === 'amber' && $count > 0 ? 'text-amber-800' : 'text-slate-950' }}">{{ $count }}</p></a>
        @endforeach
    </div>
    <div class="grid items-start gap-4 xl:grid-cols-2">
        @foreach(['low' => ['Stock to replenish', $lowPositions], 'uncounted' => ['Stock to check', $uncountedPositions]] as $kind => [$title, $positions])
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold">{{ $title }}</h2><ul class="divide-y divide-slate-100 px-4">
                @forelse($positions as $position)
                    <li class="flex min-w-0 items-start justify-between gap-3 py-3"><div class="min-w-0"><a class="text-sm font-medium text-emerald-800 hover:underline wrap-anywhere" href="{{ route('items.show', $position->item) }}">{{ $position->item->name }}</a><a class="mt-1 block text-xs text-slate-500 hover:underline" href="{{ route('locations.show', $position->location) }}">{{ $position->location->name }}</a></div><div class="text-right text-sm"><p class="font-mono">{{ \App\QuantityFormatter::format($position->quantity) }}</p><p class="text-xs text-slate-500">{{ $position->item->unit_of_measure }}</p>@if($kind === 'low')<p class="mt-1 text-xs text-amber-800">Min {{ \App\QuantityFormatter::format($position->minimum_quantity) }} · Need {{ $position->shortage() }}</p>@endif</div></li>
                @empty
                    <li class="py-4 text-sm text-slate-500">{{ $kind === 'low' ? 'No active positions below minimum.' : 'No active positions awaiting their first count.' }}</li>
                @endforelse
            </ul>@if($kind === 'low')<a class="block border-t border-slate-100 px-4 py-2 text-xs font-medium text-emerald-800 hover:underline" href="{{ route('balances.index', ['balance' => 'low']) }}">View restock watchlist</a>@endif</section>
        @endforeach
        @foreach(['maintenance' => ['Equipment under maintenance', $maintenanceUnits], 'spares' => ['Available spare equipment', $spareUnits]] as $kind => [$title, $units])
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold">{{ $title }}</h2><ul class="divide-y divide-slate-100 px-4">
                @forelse($units as $unit)
                    <li class="flex min-w-0 flex-wrap items-start justify-between gap-2 py-3"><div class="min-w-0"><a class="font-mono text-sm font-medium text-emerald-800 hover:underline wrap-anywhere" href="{{ route('equipment.show', $unit) }}">{{ $unit->asset_tag }}</a><p class="mt-1 text-xs text-slate-500">{{ $unit->item->name }}</p></div><p class="text-xs text-slate-500">{{ $unit->location->name }}</p></li>
                @empty
                    <li class="py-4 text-sm text-slate-500">{{ $kind === 'maintenance' ? 'No equipment under maintenance.' : 'No eligible spare equipment.' }}</li>
                @endforelse
            </ul></section>
        @endforeach
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent stocktakes</h2><a class="text-xs text-emerald-800" href="{{ route('stocktakes.index') }}">View all</a></div><ul class="divide-y divide-slate-100 px-4">
            @forelse($recentStocktakes as $session)<li class="py-3"><a class="text-sm font-medium text-emerald-800" href="{{ route('stocktakes.show', $session) }}">Stocktake #{{ $session->id }} · {{ $session->location->name }}</a><p class="mt-1 text-xs text-slate-500">{{ $session->entries_count }} counted · {{ $session->user->name }} · {{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M, H:i') }}</p></li>@empty<li class="py-4 text-sm text-slate-500">No completed stocktakes.</li>@endforelse
        </ul></section>
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent replacements</h2><a class="text-xs text-emerald-800" href="{{ route('replacements.index') }}">View all</a></div><ul class="divide-y divide-slate-100 px-4">
            @forelse($recentReplacements as $replacement)<li class="py-3"><a class="text-sm font-medium text-emerald-800" href="{{ route('replacements.show', $replacement) }}">{{ $replacement->faultyEquipment->asset_tag }} → {{ $replacement->spareEquipment->asset_tag }}</a><p class="mt-1 text-xs text-slate-500">{{ $replacement->returnedAssignment->recipient_name }} · {{ $replacement->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M, H:i') }}</p></li>@empty<li class="py-4 text-sm text-slate-500">No completed replacements.</li>@endforelse
        </ul></section>
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white xl:col-span-2"><div class="flex items-center justify-between border-b border-slate-100 px-4 py-3"><h2 class="text-sm font-semibold">Recent transactions</h2><a class="text-xs text-emerald-800" href="{{ route('movements.index') }}">Stock History</a></div>@if($recentMovements->isEmpty())<x-empty-state title="No stock transactions yet" description="" />@else<div class="table-viewport"><x-movement-table :movements="$recentMovements" :compact="true" /></div>@endif</section>
    </div>
</x-app-layout>
