<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Пакет „Сметководство“ — the bookkeeping pages; without it, the page describing the package */
class EnsureUserHasAccounting
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasAccounting()) {
            return redirect()->route('accounting.package');
        }

        return $next($request);
    }
}
