<x-app-layout :title="$location->name" :wrap-title="true" :back-url="route($location->removed_at && auth()->user()->can('manage-inventory') ? 'deleted-records.index' : 'locations.index')" :back-label="$location->removed_at && auth()->user()->can('manage-inventory') ? 'Deleted Items' : 'Locations'">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <dl class="grid min-w-0 grid-cols-2 gap-x-4 gap-y-3 text-sm sm:flex sm:flex-wrap sm:gap-6">
            <div class="min-w-0"><dt class="text-xs text-slate-500">Location code</dt><dd class="mt-1 font-mono wrap-anywhere">{{ $location->code }}</dd></div>
            @if($location->parent)<div class="min-w-0"><dt class="text-xs text-slate-500">Parent location</dt><dd class="mt-1 wrap-anywhere"><a class="text-emerald-800 hover:underline" href="{{ route('locations.show', $location->parent_id) }}">{{ $location->parent->name }}</a></dd></div>@endif
            <div><dt class="text-xs text-slate-500">Status</dt><dd class="mt-1"><x-status :record="$location" /></dd></div>
        </dl>
        <div class="flex flex-wrap items-center gap-2" aria-label="Location actions">
            @can('manage-inventory')@unless($location->trashed())<a class="button-secondary" href="{{ route('catalog.edit', ['kind' => 'locations', 'record' => $location->id]) }}">Edit location</a>@endunless @endcan
            <a class="button-secondary" href="{{ route('locations.snapshot', $location) }}">Print inventory</a>
            @can('manage-inventory')<x-record-row-actions :record="$location" kind="locations" :show-identity-links="false" />@endcan
        </div>
    </div>
    @if($children->isNotEmpty())<details class="mb-3 text-sm"><summary class="cursor-pointer text-slate-600">Sub-locations ({{ $children->count() }})</summary><ul class="mt-2 max-h-32 space-y-1 overflow-y-auto">@foreach($children as $child)<li><a class="text-emerald-800 hover:underline" href="{{ route('locations.show', $child) }}">{{ $child->name }}</a></li>@endforeach</ul></details>@endif
    <nav aria-label="Location content" class="mb-3 flex gap-4 border-b border-slate-200 text-sm">
        @foreach(['stock' => 'Stock', 'equipment' => 'Equipment'] as $value => $label)<a href="{{ route('locations.show', [$location, 'section' => $value]) }}" @if($section === $value) aria-current="page" @endif class="border-b-2 pb-2 font-medium {{ $section === $value ? 'border-emerald-600 text-emerald-800' : 'border-transparent text-slate-500' }}">{{ $label }} <span class="text-xs">{{ $value === 'stock' ? $stockTotal : $equipmentTotal }}</span></a>@endforeach
    </nav>
    @if($section === 'stock')
        @if($balances->isNotEmpty() && !$location->trashed() && $location->is_active)<div class="mb-3"><x-stock-actions :location="$location->id" /></div>@endif
        <x-table-panel :records="$balances" label="Location stock" empty-title="No stock at this location." empty-description="">
            <x-slot:emptyActions>@can('manage-inventory')@if(!$location->trashed() && $location->is_active)<a class="button-primary" href="{{ route('stock.create', ['operation' => 'receive', 'location' => $location->id]) }}">Receive stock</a>@endif @endcan</x-slot:emptyActions>
            <x-stock-positions :balances="$balances" />
        </x-table-panel>
        @if($stockTotal > 0)<a class="mt-3 inline-block text-sm text-emerald-800 hover:underline" href="{{ route('movements.index', ['location' => $location->id]) }}">Stock history at this location</a>@endif
    @else
        @if($equipmentTotal > 1 || request('equipment_status'))<form method="GET" class="mb-3 flex flex-wrap items-end gap-2"><input type="hidden" name="section" value="equipment"><label for="equipment_status" class="text-xs text-slate-500">Status<select id="equipment_status" name="equipment_status" class="form-control mt-1"><option value="">All statuses</option>@foreach(\App\Models\Equipment::Statuses as $value => $label)<option value="{{ $value }}" @selected(request('equipment_status') === $value)>{{ $label }}</option>@endforeach</select></label><button class="button-secondary">Apply</button></form>@endif
        <x-equipment-registers :equipment="$equipment" />
    @endif
</x-app-layout>
