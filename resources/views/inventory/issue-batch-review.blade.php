<x-app-layout title="Review stock issue">
    <div class="mx-auto w-full max-w-4xl">
        <dl class="mb-3 flex flex-wrap gap-x-6 gap-y-2 text-sm"><div><dt class="text-xs text-slate-500">Source location</dt><dd class="font-medium wrap-anywhere">{{ $location->name }} ({{ $location->code }})</dd></div>@if($scope['data']['reference'])<div><dt class="text-xs text-slate-500">Reference</dt><dd class="wrap-anywhere">{{ $scope['data']['reference'] }}</dd></div>@endif</dl>
        @if($scope['data']['reason'])<dl class="mb-3 text-sm"><dt class="text-xs text-slate-500">Notes</dt><dd class="wrap-anywhere">{{ $scope['data']['reason'] }}</dd></dl>@endif
        <div class="table-viewport rounded-xl border border-slate-200 bg-white"><table class="data-table" aria-label="Issue preview"><thead><tr><th>Item</th><th>Available</th><th>Quantity to issue</th><th>Stock after issue</th></tr></thead><tbody>
            @foreach($scope['rows'] as $row)
                <tr><td data-label="Item"><div class="cell-content"><p class="font-medium wrap-anywhere">{{ $items[$row['item_id']]->name }}</p><p class="text-xs text-slate-500 wrap-anywhere">{{ $items[$row['item_id']]->code }}</p><p class="text-xs text-slate-500">{{ $items[$row['item_id']]->unit_of_measure }}</p></div></td><td data-label="Available"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($row['quantity_before']) }}</span></td><td data-label="Quantity to issue"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($row['quantity']) }}</span></td><td data-label="Stock after issue"><span class="cell-content font-mono">{{ \App\QuantityFormatter::format($row['quantity_after']) }}</span></td></tr>
            @endforeach
        </tbody></table></div>
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('issue-batches.store') }}" data-submit-once>@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="button-primary">Confirm issue ({{ count($scope['rows']) }} {{ count($scope['rows']) === 1 ? 'item' : 'items' }})</button></form>
            <form method="POST" action="{{ route('issue-batches.edit') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="button-secondary">Edit issue</button></form>
            <a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'location' => $scope['data']['location_id']]) }}">Cancel</a>
        </div>
    </div>
</x-app-layout>
