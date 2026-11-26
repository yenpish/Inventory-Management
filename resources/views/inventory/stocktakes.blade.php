<x-app-layout title="Stocktakes">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-slate-600">Physical checks for several items at one location.</p>@can('manage-inventory')<a class="button-primary" href="{{ route('stocktakes.create') }}">Start stocktake</a>@endcan</div>
    <x-table-panel :records="$sessions" label="Stocktakes" empty-title="No stocktakes completed" empty-description="Completed location checks will appear here.">
        <table class="data-table" aria-label="Stocktake sessions"><thead><tr><th>Session</th><th>Location</th><th>Counted items</th><th>Recorded by</th></tr></thead><tbody>
            @foreach($sessions as $session)
                <tr><td data-label="Session"><div class="cell-content"><a class="font-medium text-emerald-800 hover:underline" href="{{ route('stocktakes.show', $session) }}">Stocktake #{{ $session->id }}</a><p class="text-xs text-slate-500">{{ $session->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p></div></td><td data-label="Location"><span class="cell-content">{{ $session->location->name }}</span></td><td data-label="Counted items"><span class="cell-content">{{ $session->entries_count }}</span></td><td data-label="Recorded by"><span class="cell-content">{{ $session->user->name }}</span></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
