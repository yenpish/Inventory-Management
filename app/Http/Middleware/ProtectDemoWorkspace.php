<?php

namespace App\Http\Middleware;

use App\DemoWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ProtectDemoWorkspace
{
    public function __construct(private DemoWorkspace $workspace) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $this->workspace->candidate()) {
            $this->workspace->assertSafe();

            return DB::transaction(function () use ($request, $next): Response {
                $this->workspace->lock();

                return $next($request);
            }, attempts: 3);
        }

        return $next($request);
    }
}
