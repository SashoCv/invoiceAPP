<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class AgencyController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: ['update']),
        ];
    }

    public function edit(Request $request): Response
    {
        return Inertia::render('Settings/Agency', [
            'agency' => $request->user()->agency,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // ЕДБ/ЕМБС се внесуваат со празни места или со точки — ги чистиме пред проверка.
        $request->merge([
            'tax_number' => $this->digitsOnly($request->input('tax_number'), keepMk: true),
            'registration_number' => $this->digitsOnly($request->input('registration_number')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            // ЕДБ: 13 цифри, со или без префиксот МК/MK за ДДВ обврзник
            'tax_number' => ['nullable', 'string', 'regex:/^(MK)?\d{13}$/u'],
            // ЕМБС: 7 цифри (стари субјекти може да имаат 8)
            'registration_number' => ['nullable', 'string', 'regex:/^\d{7,8}$/'],
            'authorized_person' => ['nullable', 'string', 'max:255'],
            'display_currency' => ['nullable', 'string', 'in:MKD,EUR,USD'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ], [
            'tax_number.regex' => __('settings.tax_number_invalid'),
            'registration_number.regex' => __('settings.registration_number_invalid'),
        ]);

        // Колоната country не прифаќа NULL — празно поле значи домашна фирма.
        $validated['country'] = ($validated['country'] ?? '') ?: 'Северна Македонија';

        $agency = $request->user()->agency;

        // Handle logo upload
        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($agency?->logo) {
                Storage::disk('public')->delete($agency->logo);
            }
            $validated['logo'] = $request->file('logo')->store('logos', 'public');
        } else {
            unset($validated['logo']);
        }

        // Handle logo removal
        if ($request->boolean('remove_logo') && $agency?->logo) {
            Storage::disk('public')->delete($agency->logo);
            $validated['logo'] = null;
        }

        if ($agency) {
            $agency->update($validated);
        } else {
            $request->user()->agency()->create($validated);
        }

        return back()->with('success', __('toast.agency_updated'));
    }

    /** Ги остава само цифрите (и префиксот MK за ЕДБ). Празно → null. */
    private function digitsOnly(?string $value, bool $keepMk = false): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $v = mb_strtoupper(preg_replace('/[\s.\-\/]/u', '', $value));
        $v = str_replace('МК', 'MK', $v); // кирилично МК → латинично
        if ($keepMk && str_starts_with($v, 'MK')) {
            return 'MK' . substr($v, 2);
        }

        return $v;
    }
}
