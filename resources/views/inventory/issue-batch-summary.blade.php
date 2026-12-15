<x-app-layout title="Issue summary" :back-url="route('balances.index')" back-label="Current Stock">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0"><p class="text-sm font-medium">{{ $movements->count() }} {{ $movements->count() === 1 ? 'item' : 'items' }} issued · {{ $movements->first()->location->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $movements->first()->occurred_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i:s') }} · {{ $movements->first()->user?->name }}</p></div>
        <div class="flex flex-wrap gap-2"><a class="button-secondary" href="{{ route('movements.index', ['q' => $batch]) }}">View in Stock History</a><a class="button-secondary" href="{{ route('issue-batches.create', ['location' => $movements->first()->location_id]) }}">Issue more items</a></div>
    </div>
    <div class="table-viewport rounded-xl border border-slate-200 bg-white"><x-movement-table :movements="$movements" /></div>
</x-app-layout>
