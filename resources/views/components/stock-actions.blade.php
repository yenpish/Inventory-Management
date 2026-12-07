@props(['item' => null, 'location' => null])
@can('manage-inventory')
    <div class="flex flex-wrap gap-2" aria-label="Stock actions">
        <a class="button-secondary" href="{{ route('stock.create', ['operation' => 'receive', 'item' => $item, 'location' => $location]) }}">Receive</a>
        {{ $afterReceive ?? '' }}
        <a class="button-secondary" href="{{ route('stock.create', ['operation' => 'issue', 'item' => $item, 'location' => $location]) }}">Issue</a>
        <a class="button-secondary" href="{{ route('transfers.create', ['item' => $item, 'from_location_id' => $location]) }}">Transfer</a>
        <a class="button-secondary" href="{{ route('stocktakes.create', ['item' => $item, 'location' => $location]) }}">Count stock</a>
        {{ $slot }}
    </div>
@endcan
