<x-app-layout :title="$item->name" :wrap-title="true" :back-url="route($item->removed_at && auth()->user()->can('manage-inventory') ? 'deleted-records.index' : 'items.index')" :back-label="$item->removed_at && auth()->user()->can('manage-inventory') ? 'Deleted Items' : 'Items'">
    <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <dl class="grid min-w-0 flex-1 basis-96 grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-3 xl:grid-cols-5">
                <div class="min-w-0"><dt class="text-xs text-slate-500">Item code</dt><dd class="mt-1 font-mono wrap-anywhere">{{ $item->code }}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">Category</dt><dd class="mt-1 wrap-anywhere">{{ $item->category->name }}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">Unit of measure</dt><dd class="mt-1 wrap-anywhere">{{ $item->unit_of_measure }}</dd></div>
                <div><dt class="text-xs text-slate-500">Tracking type</dt><dd class="mt-1"><x-badge>{{ ucfirst($item->tracking_type) }}</x-badge></dd></div>
                <div><dt class="text-xs text-slate-500">Status</dt><dd class="mt-1"><x-status :record="$item" /></dd></div>
            </dl>
            @can('manage-inventory')
                <div class="flex flex-wrap items-center gap-2" aria-label="Item actions">
                    @unless($item->trashed())<a class="button-secondary" href="{{ route('catalog.edit', ['kind' => 'items', 'record' => $item->id]) }}">Edit item</a>@endunless
                    <x-record-row-actions :record="$item" kind="items" :show-identity-links="false" />
                </div>
            @endcan
        </div>
        @if($item->description)<div class="mt-3 border-t border-slate-100 pt-3"><p class="text-xs text-slate-500">Description</p><p class="mt-1 text-sm text-slate-600 whitespace-pre-line wrap-anywhere">{{ $item->description }}</p></div>@endif
    </div>
    @if($item->tracking_type === 'stock')
        @if($balances->isNotEmpty() && !$item->trashed() && $item->is_active)<div class="mb-3"><x-stock-actions :item="$item->id" /></div>@endif
        <div class="mb-3 flex flex-wrap justify-between gap-3"><h2 class="font-semibold">Stock by location</h2><a class="text-sm text-slate-600 hover:underline" href="{{ route('counts.index', ['item' => $item->id]) }}">Count history</a></div>
        <x-table-panel :records="$balances" label="Item stock" empty-title="No recorded stock positions" empty-description=""><x-slot:emptyActions>@can('manage-inventory')@if(!$item->trashed() && $item->is_active)<a class="button-primary" href="{{ route('stock.create', ['operation' => 'receive', 'item' => $item->id]) }}">Receive stock</a>@endif @endcan</x-slot:emptyActions><x-stock-positions :balances="$balances" /></x-table-panel>
        @if($movements->isNotEmpty())<div class="mt-4 mb-3 flex flex-wrap items-center justify-between gap-3"><h2 class="font-semibold">Recent movements</h2>@can('manage-inventory')@if(!$item->trashed() && $item->is_active)<a class="text-sm text-slate-600 hover:underline" href="{{ route('stock.create', ['operation' => 'adjust', 'item' => $item->id]) }}">Record correction</a>@endif @endcan</div><x-table-panel :records="$movements" label="Item operations" empty-title="No stock operations recorded" empty-description="Receipts, issues, corrections and linked transfers will appear here."><x-movement-table :movements="$movements" /></x-table-panel>@endif
    @else
        <div class="mb-3 flex flex-wrap justify-between gap-3"><h2 class="font-semibold">Registered units</h2>@can('manage-inventory')@if(!$item->trashed() && $item->is_active)<a class="button-primary" href="{{ route('equipment.create', ['item' => $item->id]) }}">Register equipment</a>@endif @endcan</div><x-equipment-registers :equipment="$equipment" />
    @endif
</x-app-layout>
