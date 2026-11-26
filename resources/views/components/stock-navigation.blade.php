<nav aria-label="Stock sections" class="mb-4 grid grid-cols-3 gap-1 border-b border-slate-200 text-xs sm:flex sm:text-sm">
    @foreach(['balances.index' => 'Current Stock', 'movements.index' => 'Stock History', 'counts.index' => 'Count history'] as $route => $label)
        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif @class(['min-w-0 border-b-2 px-2 py-2 text-center font-medium sm:px-3', 'border-emerald-600 text-emerald-800' => request()->routeIs($route), 'border-transparent text-slate-500 hover:text-slate-900' => !request()->routeIs($route)])>{{ $label }}</a>
    @endforeach
</nav>
