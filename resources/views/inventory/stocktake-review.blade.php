<x-app-layout title="Review count">
    <x-form-errors />
    <p class="mb-3 text-sm">{{ $scope['location_name'] }}: {{ count($scope['rows']) }} counted, {{ collect($scope['rows'])->where('difference', '!==', '0.0000')->count() }} {{ collect($scope['rows'])->where('difference', '!==', '0.0000')->count() === 1 ? 'discrepancy' : 'discrepancies' }}</p>
    <p class="mb-4 text-sm text-slate-600">{{ $scope['reason'] }}</p>
    <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table table-middle" aria-label="Reviewed stocktake"><thead><tr><th class="w-[50%]">Item</th><th class="numeric-cell w-[30%]">Recorded → counted</th><th class="numeric-cell w-[20%]">Correction</th></tr></thead><tbody>
        @foreach($scope['rows'] as $row)
            <tr><td data-label="Item"><div class="cell-content font-medium">{{ $row['name'] }}<p class="text-xs text-slate-500">{{ $row['code'] }}</p></div></td><td data-label="Recorded → counted" class="numeric-cell"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($row['recorded_quantity']) }} → {{ \App\QuantityFormatter::format($row['counted_quantity']) }} {{ $row['unit'] }}</span></td><td data-label="Correction" class="numeric-cell"><div class="cell-content"><x-badge :tone="$row['difference'] === '0.0000' ? 'slate' : 'amber'">{{ \App\QuantityFormatter::format($row['difference']) }}</x-badge></div></td></tr>
        @endforeach
    </tbody></table></div>
    <form method="POST" action="{{ route('stocktakes.store') }}" class="mt-4 flex flex-wrap gap-2" data-submit-once>@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="button-primary">Confirm count</button><button class="button-secondary" formaction="{{ route('stocktakes.edit') }}" formnovalidate>Edit counts</button><a class="button-secondary" href="{{ route('stocktakes.index') }}">Cancel</a></form>
</x-app-layout>
