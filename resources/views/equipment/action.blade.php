@php
    $destination = old('location_id');
    $reason = old('reason');
@endphp
<x-app-layout :title="$label">
    <div class="mx-auto w-full max-w-2xl">
        <form action="{{ route('equipment.actions.store', [$unit, $action]) }}" method="POST" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <x-form-errors />
            @if($token)<input type="hidden" name="token" value="{{ is_string(old('token')) ? old('token') : $token }}"><p class="text-sm wrap-anywhere">Assigned to {{ $unit->currentAssignment->recipient_name }}</p>@endif
            <p class="text-sm font-medium wrap-anywhere">{{ $unit->asset_tag }} ({{ $unit->item->name }})</p>
            <p class="text-xs text-slate-500 wrap-anywhere">{{ $unit->location->name }} ({{ \App\Models\Equipment::Statuses[$unit->status] }})</p>
            @if($action === 'transfer')
                <p class="text-xs text-slate-500">Location changes only. Any assignment stays with the same recipient.</p>
            @elseif($action === 'repair')
                <p class="text-xs text-slate-500">Equipment will be unavailable until repair is completed or it is retired.</p>
            @elseif($action === 'retire')
                <p class="text-xs text-slate-500">Retirement removes this unit from use. Its history stays intact.</p>
            @elseif($action === 'dispose')
                <p class="text-xs text-slate-500">Record physical disposal of this retired unit. Its identity and history remain.</p>
            @endif
            @if(in_array($action, ['transfer', 'repair', 'complete-repair', 'return-repair'], true))
                <div><label for="location_id" class="block text-sm font-medium">{{ $action === 'transfer' ? 'Destination' : 'Destination after this action' }} @if($action === 'transfer')<x-required-mark />@else<span class="font-normal text-slate-500">(optional)</span>@endif</label><select id="location_id" name="location_id" class="form-control mt-1" @required($action === 'transfer')><option value="">{{ $action === 'transfer' ? 'Choose a destination' : 'Keep current location' }}</option>@foreach($locations as $location)@if($location->id !== $unit->location_id)<option value="{{ $location->id }}" @selected(is_scalar($destination) && (string)$destination === (string)$location->id)>{{ $location->name }} ({{ $location->code }})</option>@endif @endforeach</select></div>
            @endif
            <div><label for="reason" class="block text-sm font-medium">{{ $action === 'complete-repair' ? 'Repair outcome' : (in_array($action, ['repair', 'return-repair'], true) ? 'Problem / reason' : 'Reason / reference') }} <x-required-mark /></label><textarea id="reason" name="reason" rows="2" maxlength="1000" required class="form-control mt-1">{{ is_string($reason) ? $reason : '' }}</textarea></div>
            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-4"><button class="button-primary">{{ $label }}</button><a class="button-secondary" href="{{ route('equipment.show', $unit) }}">Cancel</a></div>
        </form>
    </div>
</x-app-layout>
