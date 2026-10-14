<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Пакет „Сметководство“: страница со опис (без пакет) и привремена страница за делови во изработка */
class PackageController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Accounting/Package', [
            'features' => __('books.package_features'),
            'active' => $request->user()->hasAccounting(),
        ]);
    }

    public function soon(string $section): Response
    {
        return Inertia::render('Accounting/Soon', ['section' => $section]);
    }
}
