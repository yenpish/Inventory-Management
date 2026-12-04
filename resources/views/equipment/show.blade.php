<x-app-layout :title="$unit->asset_tag" :back-url="route($unit->removed_at && auth()->user()->can('manage-inventory') ? 'deleted-records.index' : 'equipment.index')" :back-label="$unit->removed_at && auth()->user()->can('manage-inventory') ? 'Deleted Items' : 'Equipment'">
    <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0"><a class="text-sm font-semibold text-slate-900 hover:underline" href="{{ route('items.show', $unit->item_id) }}">{{ $unit->item->name }}</a><p class="mt-1 text-xs text-slate-500 wrap-anywhere">{{ $unit->brand }} · {{ $unit->model }}@if($unit->serial_number) · Serial {{ $unit->serial_number }}@endif</p><p class="mt-2 text-xs text-slate-500">Registered {{ $unit->created_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p></div>
            <div class="flex flex-wrap items-center gap-2" aria-label="Equipment actions">
                @can('manage-inventory')
                    @unless($unit->trashed())<a class="button-secondary" href="{{ route('equipment.edit', $unit) }}">Edit details</a>@endunless
                @endcan
                <a class="button-secondary" href="{{ route('labels.show', $unit) }}">Print asset label</a>
                @can('manage-inventory')
                    <x-record-row-actions :record="$unit" kind="equipment" :show-identity-links="false" />
                @endcan
            </div>
        </div>
        <dl class="mt-4 grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-3"><div><dt class="text-xs text-slate-500">State</dt><dd class="mt-1"><x-badge :tone="match($unit->status) { 'available' => 'emerald', 'maintenance' => 'amber', default => 'slate' }">{{ \App\Models\Equipment::Statuses[$unit->status] }}</x-badge></dd></div><div><dt class="text-xs text-slate-500">Physical location</dt><dd class="mt-1 text-sm"><a class="font-medium hover:underline" href="{{ route('locations.show', $unit->location_id) }}">{{ $unit->location->name }}</a></dd></div><div><dt class="text-xs text-slate-500">Assigned recipient</dt><dd class="mt-1 text-sm wrap-anywhere">{{ $unit->currentAssignment?->recipient_name ?? 'Unassigned' }}</dd></div></dl>
    </div>

    <x-form-errors />
    @if($unit->trashed())
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $unit->removed_at ? 'Deleted record. Restore it from Deleted Items to make changes.' : 'Archived record. Restore it to make changes.' }}</p>
    @else
        @can('manage-inventory')
        @if(count($unit->availableActions()) || $unit->currentAssignment)
        <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap gap-2">@foreach($unit->availableActions() as $action)@if(in_array($action, ['retire', 'dispose'], true) || ($unit->item->is_active && !$unit->item->trashed()))<a class="button-secondary" href="{{ route('equipment.actions.create', [$unit, $action]) }}">{{ \App\Http\Controllers\EquipmentActionController::Labels[$action] }}</a>@endif @endforeach</div>
            @if($unit->status === 'available' && $unit->item->is_active && !$unit->item->trashed() && $unit->location->is_active && !$unit->location->trashed())
                <form action="{{ route('equipment.assign', $unit) }}" method="POST" class="mt-1 w-full border-t border-slate-100 pt-3">@csrf<input type="hidden" name="submission_key" value="{{ $submissionKey }}"><h2 class="mb-3 text-sm font-semibold">Assign equipment</h2><div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]"><x-record-input name="recipient_name" label="Recipient" placeholder="e.g. Demo Recipient" required /><x-record-input name="recipient_department" label="Department" placeholder="Optional" /><button class="button-primary">Assign</button></div></form>
            @elseif($unit->currentAssignment)
                @if($unit->item->is_active && !$unit->item->trashed() && $unit->location->is_active && !$unit->location->trashed())<a class="button-secondary" href="{{ route('replacements.create', $unit) }}">Replace equipment</a>@endif
                <form action="{{ route('equipment.return', [$unit, $unit->currentAssignment]) }}" method="POST" class="flex flex-wrap gap-2">@csrf<input type="hidden" name="submission_key" value="{{ $submissionKey }}"><button class="button-secondary">Return equipment</button><a href="{{ route('equipment.actions.create', [$unit, 'return-repair']) }}" class="button-secondary">Return for repair</a></form>
            @endif
        </div>
        @endif
        @endcan
    @endif
    @if(!$unit->trashed() && $unit->status === 'maintenance' && $replacements->isEmpty())<div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3"><p class="text-sm text-amber-900">A spare can be assigned while this unit is repaired.</p><a class="button-secondary" href="{{ route('equipment.index', ['status' => 'available', 'item' => $unit->item_id]) }}">Find an available spare</a></div>@endif
    @if($replacements->isNotEmpty())
        <div class="mb-4 flex flex-wrap gap-2">@foreach($replacements as $replacement)<a class="button-secondary" href="{{ route('replacements.show', $replacement) }}">Replacement #{{ $replacement->id }}</a>@endforeach</div>
    @endif
    <h2 class="mb-3 font-semibold">Activity</h2>
    <x-table-panel :records="$timeline" label="Equipment activity" empty-title="No operational activity yet" empty-description="">
        <ol class="divide-y divide-slate-100">@foreach($timeline as $entry)<li class="grid gap-2 p-4 sm:grid-cols-[10rem_minmax(0,1fr)]"><div class="text-xs text-slate-500"><time>{{ \Carbon\CarbonImmutable::parse($entry->occurred_at, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i:s') }}</time><p class="mt-1 wrap-anywhere">{{ $entry->actor }}</p></div><div class="min-w-0"><p class="text-sm font-semibold text-slate-900">{{ \App\Models\EquipmentEvent::Labels[$entry->kind] ?? $entry->kind }}</p><p class="mt-1 text-sm text-slate-600 wrap-anywhere">{{ $entry->detail }}</p>@if($entry->department)<p class="text-xs text-slate-500">{{ $entry->department }}</p>@endif @if($entry->from_location)<p class="mt-1 text-xs text-slate-500 wrap-anywhere">{{ $entry->from_location }} · {{ $entry->from_code }}@if($entry->from_code !== $entry->to_code) → {{ $entry->to_location }} · {{ $entry->to_code }}@endif</p>@endif</div></li>@endforeach</ol>
    </x-table-panel>
</x-app-layout>
