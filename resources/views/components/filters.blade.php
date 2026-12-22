@props(['resetUrl', 'placeholder' => 'Name or code', 'exportUrl' => null])
@php($filtered = collect(request()->only(['q', 'category', 'tracking_type', 'location', 'item', 'balance', 'type', 'from', 'to', 'records', 'kind', 'status', 'count_status']))->contains(fn ($value) => filled($value)))
<form action="{{ $resetUrl }}" method="GET" role="search" class="mb-4 flex min-w-0 flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-3">
    <label class="search-field block text-xs font-medium text-slate-600">
        <span class="mb-1.5 block">Search</span>
        <span class="relative block"><x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" /><input type="search" name="q" value="{{ request('q') }}" maxlength="100" placeholder="{{ $placeholder }}" class="form-control pl-9" /></span>
    </label>
    {{ $slot }}
    <div class="flex min-w-0 flex-wrap gap-2">
        <button type="submit" class="button-secondary">Apply</button>
        @if($filtered)<span class="inline-flex items-center text-xs font-medium text-emerald-800" role="status">Filters applied</span>@endif
        <a href="{{ $resetUrl }}" class="button-secondary">Clear</a>
        @if($exportUrl)<a href="{{ $exportUrl }}" class="button-secondary">Export CSV</a>@endif
    </div>
    @if($errors->any())
        <div role="alert" class="w-full rounded-lg bg-red-50 p-3 text-sm text-red-700"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
</form>
