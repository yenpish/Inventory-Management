@props(['kind'])
@can('manage-inventory')
    <form id="bulk-records" method="POST" action="{{ route('record-batches.preview') }}" class="mb-3 flex flex-wrap items-center gap-2" data-record-selection>
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}">
        <span class="text-sm" role="status" data-selected-count>0 selected</span>
        <button name="action" value="delete" class="button-danger disabled:cursor-not-allowed disabled:opacity-50">Delete selected</button>
        <button name="action" value="archive" class="button-secondary disabled:cursor-not-allowed disabled:opacity-50">Archive selected</button>
        <button name="action" value="restore" class="button-secondary disabled:cursor-not-allowed disabled:opacity-50">Restore selected</button>
        @if($kind === 'equipment')<button name="action" value="labels" class="button-secondary disabled:cursor-not-allowed disabled:opacity-50">Print selected labels</button>@endif
    </form>
@endcan
