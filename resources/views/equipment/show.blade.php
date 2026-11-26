<x-app-layout :title="$unit->asset_tag">
    <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
        <a href="{{ route('equipment.index') }}" class="button-secondary">Equipment</a>
        <span class="min-w-0 wrap-anywhere">{{ $unit->item->name }} · {{ $unit->brand }} {{ $unit->model }}</span>
        <span class="min-w-0 wrap-anywhere">{{ $unit->location->name }}</span>
        <x-badge>{{ \App\Models\Equipment::Statuses[$unit->status] ?? $unit->status }}</x-badge>
    </div>
    <x-form-errors />
    @can('manage-inventory')<div class="mb-3"><a class="text-xs font-medium text-slate-600 hover:underline" href="{{ route('records.show', ['equipment', $unit->id]) }}">Manage record</a></div>@endcan
    @if($unit->trashed())<p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Archived record. History is preserved; restore it before making changes.</p>@else
    @can('manage-inventory')
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach($unit->availableActions() as $action)
                @if(in_array($action, ['retire', 'dispose'], true) || ($unit->item->is_active && !$unit->item->trashed()))
                    <a class="button-secondary" href="{{ route('equipment.actions.create', [$unit, $action]) }}">{{ \App\Http\Controllers\EquipmentActionController::Labels[$action] }}</a>
                @endif
            @endforeach
        </div>
        @if($unit->status === 'available' && $unit->item->is_active && !$unit->item->trashed() && $unit->location->is_active && !$unit->location->trashed())
            <form action="{{ route('equipment.assign', $unit) }}" method="POST" class="mb-4 rounded-xl border border-slate-200 bg-white p-4">
                @csrf
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <h2 class="mb-3 text-sm font-semibold">Assign equipment</h2>
                <div class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]">
                    <x-record-input name="recipient_name" label="Recipient" placeholder="e.g. Demo Recipient" required />
                    <x-record-input name="recipient_department" label="Department" placeholder="Optional" />
                    <button class="button-primary">Assign</button>
                </div>
            </form>
        @elseif($unit->currentAssignment)
            <form action="{{ route('equipment.return', [$unit, $unit->currentAssignment]) }}" method="POST" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4">
                @csrf
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <p class="min-w-0 wrap-anywhere text-sm">Assigned to <strong>{{ $unit->currentAssignment->recipient_name }}</strong></p>
                <button class="button-primary">Return equipment</button>
            </form>
        @endif
    @endcan
    @endif
    <h2 class="mb-3 text-sm font-semibold">Equipment activity <span class="font-normal text-slate-500">· Malaysian time</span></h2>
    <x-table-panel :records="$events" label="Equipment activity" empty-title="No transfers or lifecycle changes" empty-description="">
        <table class="data-table" aria-label="Equipment activity"><thead><tr><th scope="col">Date / recorded by</th><th scope="col">Action / location</th><th scope="col">Reason / outcome</th></tr></thead><tbody>
            @foreach($events as $event)
                <tr><td data-label="Date / recorded by"><div class="cell-content"><p>{{ $event->occurred_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $event->user->name }}</p></div></td><td data-label="Action / location"><div class="cell-content"><p class="font-medium">{{ \App\Models\EquipmentEvent::Labels[$event->action] }}</p><p class="mt-1 text-xs">{{ $event->fromLocation->name }}@if($event->from_location_id !== $event->to_location_id) → {{ $event->toLocation->name }}@endif</p><p class="text-xs text-slate-500">{{ \App\Models\Equipment::Statuses[$event->status_before] }} → {{ \App\Models\Equipment::Statuses[$event->status_after] }}</p></div></td><td data-label="Reason / outcome"><div class="cell-content">{{ $event->reason }}</div></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
    <h2 class="mt-4 mb-3 text-sm font-semibold">Assignment history <span class="font-normal text-slate-500">· Malaysian time</span></h2>
    <x-table-panel :records="$history" label="Assignment history" empty-title="No assignments yet" empty-description="">
        <table class="data-table" aria-label="Assignment history">
            <thead><tr><th scope="col">Recipient</th><th scope="col">Assigned</th><th scope="col">Returned</th></tr></thead>
            <tbody>
                @foreach($history as $record)
                    <tr>
                        <td data-label="Recipient"><div class="cell-content"><p class="font-medium">{{ $record->recipient_name }}</p><p class="text-xs text-slate-500">{{ $record->recipient_department }}</p></div></td>
                        <td data-label="Assigned"><div class="cell-content"><p>{{ $record->assigned_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $record->assignedBy->name }}</p></div></td>
                        <td data-label="Returned"><div class="cell-content">
                            @if($record->returned_at)
                                <p>{{ $record->returned_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p><p class="text-xs text-slate-500">{{ $record->returnedBy->name }}</p>
                            @else
                                <x-badge>Not returned</x-badge>
                            @endif
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-table-panel>
</x-app-layout>
