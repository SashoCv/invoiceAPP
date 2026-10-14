<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Accounting\VatService;
use App\Services\PdfService;
use App\Services\StockValuationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Поставки → ДДВ и даноци: ДДВ статус и период, податоци за ДДВ-01 (дејност, потписник,
 * сметководител), мерач на прагот од 2.000.000 ден. и водич за регистрација.
 */
class TaxSettingsController extends Controller implements HasMiddleware
{
    public const CHECKLIST = ['ddv01_submitted', 'decision_received', 'efaktura_certificate', 'invoices_checked'];

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: ['update', 'register', 'checklist']),
        ];
    }

    public function __construct(private VatService $vat)
    {
    }

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $agency = $user->agency;

        return Inertia::render('Settings/Tax', [
            'agency' => $agency,
            'threshold' => $this->vat->threshold($user),
            'nextReturn' => $agency && $agency->vat_status === 'payer' ? VatService::nextReturn($agency, now()) : null,
            'checklistKeys' => self::CHECKLIST,
            'stockAtRegistration' => $agency?->vat_registered_from ? $this->stockAt($user->id, $agency->vat_registered_from->copy()->subDay()->toDateString()) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vat_status' => ['required', 'in:payer,non_payer'],
            'vat_period' => ['required', 'in:monthly,quarterly'],
            'vat_registered_from' => ['nullable', 'date'],
            'legal_form' => ['nullable', 'string', 'max:50'],
            'activity_code' => ['nullable', 'string', 'max:20'],
            'activity_description' => ['nullable', 'string', 'max:255'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_embg' => ['nullable', 'digits:13'],
            'signatory_role' => ['nullable', 'string', 'max:255'],
            'signatory_address' => ['nullable', 'string', 'max:255'],
            'signatory_email' => ['nullable', 'email', 'max:255'],
            'signatory_phone' => ['nullable', 'string', 'max:50'],
            'accountant_name' => ['nullable', 'string', 'max:255'],
            'accountant_tax_number' => ['nullable', 'string', 'max:20'],
            'accountant_address' => ['nullable', 'string', 'max:255'],
            'accountant_email' => ['nullable', 'email', 'max:255'],
            'accountant_phone' => ['nullable', 'string', 'max:50'],
        ]);

        $agency = $request->user()->agency;
        abort_unless($agency, 422, __('vat.agency_required'));
        $agency->update($validated);

        return back()->with('success', __('vat.saved'));
    }

    /** Водич: внес на датумот од решението на УЈП → обврзник од тој датум */
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate(['registered_from' => ['required', 'date']]);
        $agency = $request->user()->agency;
        abort_unless($agency, 422);

        $agency->update([
            'vat_status' => 'payer',
            'vat_registered_from' => $validated['registered_from'],
            'vat_checklist' => array_merge($agency->vat_checklist ?? [], ['decision_received' => true]),
        ]);

        return back()->with('success', __('vat.registered', ['date' => Carbon::parse($validated['registered_from'])->format('d.m.Y')]));
    }

    public function checklist(Request $request): RedirectResponse
    {
        $validated = $request->validate(['key' => ['required', 'in:' . implode(',', self::CHECKLIST)], 'done' => ['required', 'boolean']]);
        $agency = $request->user()->agency;
        abort_unless($agency, 422);
        $agency->update(['vat_checklist' => array_merge($agency->vat_checklist ?? [], [$validated['key'] => $validated['done']])]);

        return back();
    }

    /** ДДВ-01 пополнета од податоците на фирмата и мерачот (за печатење / препишување во е-Даноци) */
    public function ddv01(Request $request, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $agency = $user->agency;
        abort_unless($agency, 422, __('vat.agency_required'));

        $threshold = $this->vat->threshold($user);
        $basis = $request->get('basis', $threshold['crossed'] ? 'mandatory' : 'voluntary');
        $expected = $request->filled('expected') ? (float) $request->get('expected') : null;

        $file = $pdf->generateViewPdf('pdf.ddv01', [
            'agency' => $agency,
            'basis' => $basis,
            'startDate' => $threshold['crossed']['liable_from'] ?? $request->get('start_date'),
            'turnoverKind' => $expected !== null ? 'expected' : 'actual',
            'turnover' => $expected ?? ($threshold['crossed']['cumulative'] ?? $threshold['turnover']),
            'filledAt' => now()->format('d.m.Y'),
        ], 'ddv01');

        return response()->file($file, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="DDV-01.pdf"']);
    }

    /** Залиха на денот пред регистрацијата, по набавни цени (за проверка на претходниот ДДВ) */
    private function stockAt(int $userId, string $date): array
    {
        $balances = app(StockValuationService::class)->balancesAt($userId, $date);
        $value = array_sum(array_map(fn ($b) => $b['value'] ?? 0, $balances));

        return ['date' => $date, 'articles' => count(array_filter($balances, fn ($b) => ($b['qty'] ?? 0) > 0)), 'value' => round($value, 2)];
    }
}
