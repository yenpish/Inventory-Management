<x-app-layout title="Asset labels" :back-url="route('equipment.index')" back-label="Equipment">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden"><p class="text-sm text-slate-600">{{ $units->count() }} {{ $units->count() === 1 ? 'label' : 'labels' }} · A4 sheet · Check your printer's scale and margins.</p><button class="button-primary" data-print>Print labels</button></div>
    <div class="asset-sheet" aria-label="Printable asset labels">
        @foreach($units as $unit)
            <article class="asset-label" aria-label="Label for {{ $unit->asset_tag }}"><h2 class="asset-tag">{{ $unit->asset_tag }}</h2><p class="asset-name">{{ $unit->item->name }}</p><p>{{ $unit->brand }} · {{ $unit->model }}</p>@if($unit->serial_number)<p class="asset-serial">Serial: {{ $unit->serial_number }}</p>@endif</article>
        @endforeach
    </div>
</x-app-layout>
