<x-app-layout title="Replacements">
    <p class="mb-4 text-sm text-slate-600">Linked equipment handovers. Start a replacement from an assigned unit.</p>
    <x-table-panel :records="$replacements" label="Replacements" empty-title="No equipment replacements recorded" empty-description="Completed handovers will link the faulty unit and its spare here.">
        <table class="data-table" aria-label="Equipment replacements"><thead><tr><th>Replacement</th><th>Faulty unit → spare</th><th>Recipient</th><th>Recorded by</th></tr></thead><tbody>
            @foreach($replacements as $replacement)
                <tr><td data-label="Replacement"><div class="cell-content"><a class="font-medium text-emerald-800" href="{{ route('replacements.show', $replacement) }}">Replacement #{{ $replacement->id }}</a><p class="text-xs text-slate-500">{{ $replacement->completed_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</p></div></td><td data-label="Faulty unit → spare"><span class="cell-content font-mono text-xs">{{ $replacement->faultyEquipment->asset_tag }} → {{ $replacement->spareEquipment->asset_tag }}</span></td><td data-label="Recipient"><span class="cell-content">{{ $replacement->returnedAssignment->recipient_name }}</span></td><td data-label="Recorded by"><span class="cell-content">{{ $replacement->user->name }}</span></td></tr>
            @endforeach
        </tbody></table>
    </x-table-panel>
</x-app-layout>
