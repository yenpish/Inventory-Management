@props(['resetUrl', 'placeholder' => 'Name or code', 'exportUrl' => null])
@php($filtered = collect(request()->only(['q', 'category', 'tracking_type', 'location', 'item', 'balance', 'type', 'from', 'to', 'records', 'kind', 'status', 'count_status']))->contains(fn ($value) => filled($value)))
<form action="{{ $resetUrl }}" method="GET" role="search" class="inventory-filters mb-4 flex min-w-0 flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-3">
    <label class="search-field block text-xs font-medium text-slate-600">
        <span class="mb-1.5 block">Search</span>
        <span class="relative block"><x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" /><input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="{{ $placeholder }}" class="form-control pl-9" /></span>
    </label>
    {{ $slot }}
    <div class="filter-actions flex min-w-0 flex-wrap gap-2">
        <button type="submit" class="button-secondary">Apply</button>
        @if($filtered)<span class="inline-flex items-center text-xs font-medium text-emerald-800" role="status">Filters applied</span>@endif
        <a href="{{ $resetUrl }}" class="button-secondary">Clear</a>
        @if($exportUrl)
            <details class="relative ml-auto" data-export-menu>
                <summary class="button-secondary cursor-pointer list-none gap-1">Export <x-icon name="chevron" class="size-4" /></summary>
                <div class="absolute right-0 top-full z-20 mt-1 w-40 rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                    <a href="{{ url()->query($exportUrl, ['format' => 'xlsx']) }}" class="block rounded-md px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-emerald-600">Excel (.xlsx)</a>
                    <a href="{{ $exportUrl }}" class="block rounded-md px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-emerald-600">CSV (.csv)</a>
                </div>
            </details>
        @endif
    </div>
    @if($errors->any())
        <div role="alert" class="w-full rounded-lg bg-red-50 p-3 text-sm text-red-700"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
</form>
