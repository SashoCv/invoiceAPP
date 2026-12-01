<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Страници со опис на пакетите „Бизнис“ и „Сметководство“ (без пакет) и привремена страница за делови во изработка */
class PackageController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Accounting/Package', [
            'pkg' => 'accounting',
            'features' => __('books.package_features'),
            'active' => $request->user()->hasAccounting(),
        ]);
    }

    public function business(Request $request): Response
    {
        return Inertia::render('Accounting/Package', [
            'pkg' => 'business',
            'features' => __('books.business_package_features'),
            'active' => $request->user()->hasBusiness(),
        ]);
    }

    public function soon(string $section): Response
    {
        return Inertia::render('Accounting/Soon', ['section' => $section]);
    }
}
