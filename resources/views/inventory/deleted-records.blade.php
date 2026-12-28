<x-app-layout title="Deleted Items">
    <x-filters :reset-url="route('deleted-records.index')" placeholder="Name, code or asset tag">
        <x-select-filter name="kind" label="Record type" :options="['categories' => 'Categories', 'items' => 'Items', 'locations' => 'Locations', 'equipment' => 'Equipment']" placeholder="All records" />
    </x-filters>
    @if($records->isNotEmpty())
    <form id="bulk-records" method="POST" action="{{ route('deleted-records.preview') }}" class="record-toolbar mb-3 flex min-h-8 flex-wrap items-center gap-3 text-xs" data-record-selection>
        @csrf
        <label class="record-select-target"><input type="checkbox" data-select-all aria-label="Select all displayed records" class="size-4 accent-emerald-700"></label>
        <span role="status" aria-live="polite" data-selected-count>0 selected</span>
        <div class="flex flex-wrap gap-3" data-selection-actions hidden><button name="action" value="recover">Restore</button><button name="action" value="permanent" class="text-red-700">Delete permanently</button><button type="button" data-clear-selection>Clear selection</button></div>
        <noscript><button name="action" value="recover">Restore</button><button name="action" value="permanent">Delete permanently</button></noscript>
    </form>
    @endif
    <x-table-panel :records="$records" label="Deleted Items" empty-title="No deleted records" empty-description="">
        <table class="data-table wide-data-table table-middle" aria-label="Deleted records"><thead><tr><th><span class="sr-only">Selection</span></th><th class="w-[45%]">Record</th><th class="w-28">Type</th><th class="w-[20%]">Deleted</th><th class="actions-heading">Actions</th></tr></thead><tbody>
            @foreach($records as $record)
                <tr><td data-selection-cell><label class="record-select-target"><input type="checkbox" name="records[]" value="{{ $record->kind.':'.$record->id }}" form="bulk-records" data-record-select aria-label="Select {{ $record->name }}" class="size-4 accent-emerald-700"></label></td>
                    <td data-record-identity data-label="Record"><div class="cell-content font-medium">@if($record->kind !== 'categories')<a class="text-emerald-800 hover:underline" href="{{ route($record->kind.'.show', $record->id) }}">{{ $record->name }}</a>@else{{ $record->name }}@endif @if($record->code !== $record->name)<p class="font-mono text-xs text-slate-500">{{ $record->code }}</p>@endif @if($record->archived_before_removal)<p class="text-xs font-normal text-slate-500">Previously archived</p>@endif</div></td>
                    <td data-label="Type"><span class="cell-content">{{ ['categories' => 'Category', 'items' => 'Item', 'locations' => 'Location', 'equipment' => 'Equipment'][$record->kind] }}</span></td>
                    <td data-label="Deleted"><span class="cell-content text-xs">{{ \Carbon\CarbonImmutable::parse($record->removed_at, 'UTC')->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</span></td>
                    <td data-actions-cell><div class="record-actions">@foreach(['recover' => 'Restore', 'permanent' => 'Delete permanently'] as $action => $label)<form method="POST" action="{{ route('deleted-records.preview') }}">@csrf<input type="hidden" name="records[]" value="{{ $record->kind.':'.$record->id }}"><input type="hidden" name="action" value="{{ $action }}"><button class="{{ $action === 'permanent' ? 'text-red-700' : 'text-emerald-800' }}" aria-label="{{ $label }} {{ $record->name }}">{{ $label }}</button></form>@endforeach</div></td>
                </tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
