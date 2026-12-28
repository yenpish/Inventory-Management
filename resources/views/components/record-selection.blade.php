@props(['kind', 'records'])
@if($records->isNotEmpty())
@can('manage-inventory')
    <form id="bulk-records" method="POST" action="{{ route('record-batches.preview') }}" class="record-toolbar mb-3 flex min-h-8 flex-wrap items-center gap-3 text-xs" data-record-selection>
        @csrf
        @foreach(request()->only(['q', 'status', 'records', 'item', 'location', 'category', 'tracking_type', 'page']) as $filter => $value)
            @if(is_scalar($value))<input type="hidden" name="return_filters[{{ $filter }}]" value="{{ $value }}">@endif
        @endforeach<input type="hidden" name="origin" value="listing">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <label class="record-select-target"><input type="checkbox" data-select-all aria-label="Select all displayed records" title="Select all displayed records" class="size-4 rounded border-slate-300 accent-emerald-700"></label>
        <span class="text-slate-500 tabular-nums" role="status" aria-live="polite" data-selected-count>0 selected</span>
        <div class="flex flex-wrap items-center gap-3" data-selection-actions hidden>
            <button name="action" value="delete" class="font-medium text-red-700 hover:underline" aria-label="Delete selected records">Delete</button>
            <button name="action" value="archive" class="font-medium text-slate-700 hover:underline" aria-label="Archive selected records">Archive</button>
            <button name="action" value="restore" class="font-medium text-slate-700 hover:underline" aria-label="Restore selected records">Restore</button>
            <button type="button" data-clear-selection class="text-slate-500 hover:underline">Clear selection</button>
            @if($kind === 'equipment')<button name="action" value="labels" class="text-slate-700 hover:underline">Print labels</button>@endif
        </div>
        <noscript><button name="action" value="delete">Delete</button> <button name="action" value="archive">Archive</button> <button name="action" value="restore">Restore</button></noscript>
    </form>
@endcan

@endif
