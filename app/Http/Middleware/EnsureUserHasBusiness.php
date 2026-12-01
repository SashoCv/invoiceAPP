<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Пакет „Бизнис“ — магацин, Shopify, банкарски изводи и извештаи; без него, страницата со опис на пакетот */
class EnsureUserHasBusiness
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasBusiness()) {
            return $request->expectsJson()
                ? response()->json(['message' => __('books.business_package_cta')], 403)
                : redirect()->route('package.business');
        }

        return $next($request);
    }
}
