<x-app-layout title="Location inventory" :back-url="route('locations.show', $location)" :back-label="$location->name">
    <div class="inventory-report">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><h2 class="text-lg font-semibold wrap-anywhere">{{ $location->name }}</h2><p class="text-xs text-slate-500">{{ $location->code }}</p><p class="text-xs text-slate-500">Generated {{ $generatedAt->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }} MYT</p><p class="mt-1 text-xs text-slate-500">Current records at this location. Sub-locations excluded.</p><x-status :record="$location" /></div><button class="button-secondary print:hidden" data-print>Print inventory</button></div>
        <h2 class="mb-2 text-sm font-semibold">Recorded stock</h2>
        @if($balances->isEmpty())<p class="mb-4 text-sm text-slate-500">No stock at this location.</p>@else
        <div class="table-viewport mb-4"><table class="data-table" aria-label="Location stock snapshot"><thead><tr><th>Item</th><th>Recorded</th><th>Minimum</th><th>To minimum</th></tr></thead><tbody>
        @foreach($balances as $balance)<tr><td data-label="Item"><a class="font-medium hover:underline" href="{{ route('items.show', $balance->item_id) }}">{{ $balance->item->name }}</a><p class="text-xs text-slate-500">{{ $balance->item->code }} ({{ $balance->item->unit_of_measure }})</p>@if(!$balance->item->is_active)<span class="text-xs text-slate-500">Inactive item</span>@endif</td><td data-label="Recorded">{{ \App\QuantityFormatter::format($balance->quantity) }}</td><td data-label="Minimum">{{ $balance->minimum_quantity === null ? 'Not set' : \App\QuantityFormatter::format($balance->minimum_quantity) }}</td><td data-label="To minimum">{{ $balance->minimum_quantity === null ? 'Not set' : $balance->shortage() }}@if($balance->below_minimum) <span class="text-xs font-medium text-amber-800">Below minimum</span>@endif</td></tr>@endforeach
        </tbody></table></div>@endif
        <h2 class="mb-2 text-sm font-semibold">Equipment</h2>
        @if($equipment->isEmpty())<p class="text-sm text-slate-500">No equipment at this location.</p>@else
        <div class="table-viewport"><table class="data-table" aria-label="Location equipment snapshot"><thead><tr><th>Asset tag / item</th><th>Brand / model</th><th>State</th><th>Recipient</th></tr></thead><tbody>
        @foreach($equipment as $unit)<tr><td data-label="Asset tag / item"><a class="font-mono font-semibold hover:underline" href="{{ route('equipment.show', $unit) }}">{{ $unit->asset_tag }}</a><p class="text-xs text-slate-500">{{ $unit->item->name }}</p></td><td data-label="Brand / model">{{ trim($unit->brand.' '.$unit->model) }}</td><td data-label="State">{{ \App\Models\Equipment::Statuses[$unit->status] }}</td><td data-label="Recipient">{{ $unit->currentAssignment?->recipient_name ?? 'Unassigned' }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </div>
</x-app-layout>
