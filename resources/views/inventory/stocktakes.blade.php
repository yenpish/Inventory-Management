<x-app-layout title="Stocktakes">
    <div class="mb-3 flex flex-wrap items-center gap-3">@can('manage-inventory')<a class="button-primary" href="{{ route('stocktakes.create') }}">Count stock</a>@endcan<a class="text-sm font-medium text-emerald-800 hover:underline" href="{{ route('counts.index') }}">Count history</a></div>
    <x-table-panel :records="$sessions" label="Stocktakes" empty-title="No stocktakes completed" empty-description="">
        <table class="data-table table-middle" aria-label="Stocktake sessions"><thead><tr><th class="w-[22%]">Session</th><th class="w-[33%]">Location</th><th class="numeric-cell w-32">Counted items</th><th>Recorded by</th></tr></thead><tbody>
            @foreach($sessions as $session)
                <tr><td data-record-identity data-label="Session"><div class="cell-content"><a class="font-medium text-emerald-800 hover:underline" href="{{ route('stocktakes.show', $session) }}">Stocktake #{{ $session->id }}</a><p class="text-xs text-slate-500">{{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p></div></td><td data-label="Location"><span class="cell-content">{{ $session->location->name }}</span></td><td data-label="Counted items" class="numeric-cell"><span class="cell-content">{{ $session->entries_count }}</span></td><td data-label="Recorded by"><span class="cell-content">{{ $session->user->name }}</span></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
