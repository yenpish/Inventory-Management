@props(['record', 'kind', 'eligibility'])
@php
    $label = $record->name ?? $record->asset_tag;
    $viewUrl = match($kind) {
        'categories' => route('items.index', ['category' => $record->id]),
        'equipment' => route('equipment.show', $record),
        default => route($kind.'.show', $record),
    };
@endphp
<div class="cell-content flex flex-wrap items-center gap-x-3 gap-y-2 text-xs">
    <a href="{{ $viewUrl }}" class="font-medium text-emerald-800 hover:underline">View<span class="sr-only"> {{ $label }}</span></a>
    @unless($record->trashed())
        <a href="{{ $kind === 'equipment' ? route('equipment.edit', $record) : route('catalog.edit', ['kind' => $kind, 'record' => $record->id]) }}" class="font-medium text-slate-700 hover:underline">Edit<span class="sr-only"> {{ $label }}</span></a>
    @endunless
    @foreach(['delete' => 'Delete', ($record->trashed() ? 'restore' : 'archive') => ($record->trashed() ? 'Restore' : 'Archive')] as $action => $caption)
        @php($reason = $eligibility[$action] ?? null)
        @if($reason)
            <details class="basis-full text-slate-500"><summary class="cursor-pointer {{ $action === 'delete' ? 'text-red-700' : '' }}">{{ $caption }} unavailable</summary><p class="mt-1 max-w-xs text-xs">{{ $reason }}</p></details>
        @else
            <form method="POST" action="{{ route('record-batches.preview') }}">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <input type="hidden" name="ids[]" value="{{ $record->id }}">
                <input type="hidden" name="action" value="{{ $action }}">
                <button class="font-medium underline-offset-2 hover:underline {{ $action === 'delete' ? 'text-red-700' : 'text-slate-700' }}" aria-label="{{ $caption }} {{ $label }}">{{ $caption }}</button>
            </form>
        @endif
    @endforeach
</div>
