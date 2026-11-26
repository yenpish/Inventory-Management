<nav aria-label="Stock sections" class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm">
    @foreach(['balances.index' => 'Current Stock', 'movements.index' => 'Stock History', 'counts.index' => 'Count history'] as $route => $label)
        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif @class(['shrink-0 border-b-2 px-3 py-2 font-medium', 'border-emerald-600 text-emerald-800' => request()->routeIs($route), 'border-transparent text-slate-500 hover:text-slate-900' => !request()->routeIs($route)])>{{ $label }}</a>
    @endforeach
</nav>
