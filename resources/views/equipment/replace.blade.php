@php
    $input = [];
    foreach (['spare_id', 'repair_location', 'spare_location'] as $field) {
        $value = old($field);
        $input[$field] = is_scalar($value) ? (string) $value : '';
    }
@endphp
<x-app-layout title="Replace equipment" :back-url="route('equipment.show', $faulty)" :back-label="$faulty->asset_tag">
    <div class="mx-auto w-full max-w-4xl">
    <x-form-errors />
    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-4"><h2 class="mb-2 text-xs font-medium uppercase text-slate-500">Faulty unit</h2><p class="font-mono text-lg font-semibold">{{ $faulty->asset_tag }}</p><p class="mt-1 text-sm">{{ $faulty->item->name }} (Assigned)</p><dl class="mt-3 space-y-2 text-sm"><div><dt class="text-xs text-slate-500">Recipient</dt><dd>{{ $faulty->currentAssignment->recipient_name }} @if($faulty->currentAssignment->recipient_department) ({{ $faulty->currentAssignment->recipient_department }}) @endif</dd></div><div><dt class="text-xs text-slate-500">Physical location</dt><dd>{{ $faulty->location->name }}</dd></div></dl></section>
        <section class="rounded-xl border border-slate-200 bg-white p-4"><h2 class="mb-2 text-xs font-medium uppercase text-slate-500">Replacement</h2><p class="text-sm">Choose an available unit of the same asset item. The current recipient will receive it.</p><p class="mt-3 text-sm text-slate-600">Select destinations only when the units are physically moved.</p></section>
    </div>
    @if($spares->isEmpty())
        <p class="text-sm text-amber-900">No available spare for this item.</p><a class="button-secondary mt-3" href="{{ route('equipment.create', ['item' => $faulty->item_id]) }}">Register equipment</a>
    @else
        <form method="POST" action="{{ route('replacements.preview', $faulty) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4">
            @csrf
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <label class="text-sm font-medium sm:col-span-2">Replacement unit <x-required-mark /><select name="spare_id" required class="form-control mt-1"><option value="">Choose an available spare</option>@foreach($spares as $spare)<option value="{{ $spare->id }}" @selected($input['spare_id'] === (string) $spare->id)>{{ $spare->asset_tag }} ({{ trim($spare->brand.' '.$spare->model) }}, {{ $spare->location->name }})</option>@endforeach</select></label>
                <label class="text-sm font-medium">Faulty unit destination (optional)<select name="repair_location" class="form-control mt-1"><option value="">Keep current location</option>@foreach($locations as $place)<option value="{{ $place->id }}" @selected($input['repair_location'] === (string) $place->id)>{{ $place->name }}</option>@endforeach</select></label>
                <label class="text-sm font-medium">Spare destination (optional)<select name="spare_location" class="form-control mt-1"><option value="">Keep current location</option>@foreach($locations as $place)<option value="{{ $place->id }}" @selected($input['spare_location'] === (string) $place->id)>{{ $place->name }}</option>@endforeach</select></label>
                <x-record-input name="problem" label="Fault / problem" placeholder="e.g. Keyboard failure" required />
                <x-record-input name="reason" label="Replacement reason" placeholder="e.g. Keep branch work running" required />
            </div>
            <div class="flex flex-wrap gap-2"><button class="button-primary">Review replacement</button><a class="button-secondary" href="{{ route('equipment.show', $faulty) }}">Cancel</a></div>
        </form>
    @endif
    </div>
</x-app-layout>
