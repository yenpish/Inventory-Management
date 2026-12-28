<x-app-layout title="Replacements">
    @can('manage-inventory')<div class="mb-3"><a class="text-sm font-medium text-emerald-800 hover:underline" href="{{ route('equipment.index', ['status' => 'assigned']) }}">Choose equipment to replace</a></div>@endcan
    <x-table-panel :records="$replacements" label="Replacements" empty-title="No equipment replacements recorded" empty-description="">
        <table class="data-table table-middle" aria-label="Equipment replacements"><thead><tr><th class="w-[20%]">Replacement</th><th class="w-[35%]">Faulty unit → spare</th><th class="w-[25%]">Recipient</th><th class="w-[20%]">Recorded by</th></tr></thead><tbody>
            @foreach($replacements as $replacement)
                <tr><td data-record-identity data-label="Replacement"><div class="cell-content"><a class="font-medium text-emerald-800" href="{{ route('replacements.show', $replacement) }}">Replacement #{{ $replacement->id }}</a><p class="text-xs text-slate-500">{{ $replacement->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p></div></td><td data-label="Faulty unit → spare"><span class="cell-content font-mono text-xs">{{ $replacement->faultyEquipment->asset_tag }} → {{ $replacement->spareEquipment->asset_tag }}</span></td><td data-label="Recipient"><span class="cell-content">{{ $replacement->returnedAssignment->recipient_name }}</span></td><td data-label="Recorded by"><span class="cell-content">{{ $replacement->user->name }}</span></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
