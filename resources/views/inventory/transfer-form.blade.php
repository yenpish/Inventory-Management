@php
    $input = [];
    foreach (['item_id', 'from_location_id', 'to_location_id'] as $field) {
        $value = old($field, request($field === 'item_id' ? 'item' : $field));
        $input[$field] = is_scalar($value) ? (string) $value : '';
    }
@endphp
<x-app-layout title="Transfer stock">
    <div class="mx-auto w-full max-w-3xl">
        <form method="POST" action="{{ route('transfers.store') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            <x-form-errors />
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label for="item_id" class="block text-sm font-medium">Stock item <x-required-mark /></label><select id="item_id" name="item_id" required class="form-control mt-1"><option value="">Choose an item</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected($input['item_id'] === (string)$item->id)>{{ $item->code }} ({{ $item->name }}, {{ $item->unit_of_measure }})</option>@endforeach</select></div>
                @foreach(['from_location_id' => 'From location', 'to_location_id' => 'To location'] as $field => $label)
                    <div><label for="{{ $field }}" class="block text-sm font-medium">{{ $label }} <x-required-mark /></label><select id="{{ $field }}" name="{{ $field }}" required class="form-control mt-1"><option value="">Choose a location</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected($input[$field] === (string)$location->id)>{{ $location->name }} ({{ $location->code }})</option>@endforeach</select></div>
                @endforeach
                <x-record-input name="quantity" label="Quantity" placeholder="e.g. 2.25" inputmode="decimal" hint="Up to 4 decimal places." required />
                <x-record-input name="reference" label="Reference" placeholder="e.g. BRANCH-014" />
                <div class="sm:col-span-2"><x-record-input name="reason" label="Transfer reason" placeholder="e.g. Replenish branch supplies" required /></div>
            </div>
            @if($items->isEmpty() || $locations->count() < 2)<p class="text-sm text-amber-700">An active stock item and two locations are needed.</p><a class="text-sm text-emerald-700 underline" href="{{ route('catalog.create', ['kind' => 'locations']) }}">Add location</a>@endif
            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-4"><button class="button-primary disabled:opacity-50" @disabled($items->isEmpty() || $locations->count() < 2)>Transfer stock</button><a class="button-secondary" href="{{ route('balances.index') }}">Cancel</a></div>
        </form>
    </div>
</x-app-layout>
