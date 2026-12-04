<x-app-layout title="Asset labels" :back-url="route('equipment.index')" back-label="Equipment">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden"><p class="text-sm text-slate-600">{{ $units->count() }} {{ $units->count() === 1 ? 'label' : 'labels' }} · A4 sheet · Check your printer's scale and margins.</p><button class="button-secondary" data-print>Print labels</button></div>
    @if(!str_starts_with(rtrim(config('app.url'), '/').'/', request()->getSchemeAndHttpHost().'/'))
        <p class="mb-3 text-sm text-amber-800 print:hidden">Label links use {{ config('app.url') }}. This differs from the current site; check the configured application URL before printing.</p>
    @endif
    <div class="asset-sheet" aria-label="Printable asset labels">
        @foreach($units as $unit)
            <article class="asset-label" aria-label="Label for {{ $unit->asset_tag }}"><div class="asset-label-text"><h2 class="asset-tag">{{ $unit->asset_tag }}</h2><p class="asset-name">{{ $unit->item->name }}</p><p>{{ $unit->brand }} · {{ $unit->model }}</p>@if($unit->serial_number)<p class="asset-serial">Serial: {{ $unit->serial_number }}</p>@endif</div><a class="asset-qr" href="{{ $qr->url($unit) }}" aria-label="Open equipment {{ $unit->asset_tag }}"><img src="{{ $qr->image($unit) }}" alt="QR code for {{ $unit->asset_tag }}" width="256" height="256"></a></article>
        @endforeach
    </div>
</x-app-layout>
