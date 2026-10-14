<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Пристап „само читање“: сметководителот може да гледа, но не и да менува */
class EnforceAccountantRole
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get('accountant_role') === 'readonly'
            && !in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && !$request->is('company/back', 'logout')) {
            return back()->with('error', __('access.readonly'));
        }

        return $next($request);
    }
}
