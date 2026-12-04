@props(['record', 'kind', 'eligibility' => [], 'showIdentityLinks' => true])
@php
    $label = $record->name ?? $record->asset_tag;
    $viewUrl = match($kind) { 'categories' => route('items.index', ['category' => $record->id]), 'equipment' => route('equipment.show', $record), default => route($kind.'.show', $record) };
@endphp
@if(!$record->removed_at)
<div class="cell-content record-actions {{ $showIdentityLinks ? '' : 'record-actions-detail' }}">
    @if($showIdentityLinks)
    <a href="{{ $viewUrl }}" class="font-medium text-emerald-800 hover:underline">View<span class="sr-only"> {{ $label }}</span></a>
    @unless($record->trashed())
        <a href="{{ $kind === 'equipment' ? route('equipment.edit', $record) : route('catalog.edit', ['kind' => $kind, 'record' => $record->id]) }}" class="font-medium text-slate-700 hover:underline">Edit<span class="sr-only"> {{ $label }}</span></a>
    @endunless
    @endif
    @foreach([($record->trashed() ? 'restore' : 'archive') => ($record->trashed() ? 'Restore' : 'Archive'), 'delete' => 'Delete'] as $action => $caption)
        <form method="POST" action="{{ route('record-batches.preview') }}">
            @csrf
        @foreach(request()->only(['q', 'status', 'records', 'item', 'location', 'category', 'tracking_type', 'page']) as $filter => $value)
            @if(is_scalar($value))<input type="hidden" name="return_filters[{{ $filter }}]" value="{{ $value }}">@endif
        @endforeach
            <input type="hidden" name="origin" value="{{ $showIdentityLinks ? 'listing' : 'detail' }}">
            <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="ids[]" value="{{ $record->id }}"><input type="hidden" name="action" value="{{ $action }}">
            <button class="{{ $showIdentityLinks ? ('font-medium hover:underline '.($action === 'delete' ? 'text-red-700' : 'text-slate-700')) : ($action === 'delete' ? 'button-danger-secondary' : 'button-secondary') }}" aria-label="{{ $caption }} {{ $label }}">{{ $caption }}</button>
        </form>
    @endforeach
</div>

@endif
