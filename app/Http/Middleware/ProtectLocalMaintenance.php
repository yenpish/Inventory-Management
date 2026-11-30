<?php

namespace App\Http\Middleware;

use App\LocalMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProtectLocalMaintenance
{
    public function __construct(private LocalMaintenance $maintenance) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $this->maintenance->candidate()) {
            return $this->maintenance->withLock(fn (): Response => $next($request));
        }

        return $next($request);
    }
}
