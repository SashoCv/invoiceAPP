<?php

namespace App\Http\Controllers;

use App\Models\DailyFiscalReport;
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
 * Образец ЕТ — Евиденција во трговија (Trade ledger).
 *
 * Kept at продажни цени со ДДВ. Each accounting document is one row: inputs carry
 * набавна (кол. 5) and продажна (кол. 6) вредност; the daily нивелација lowers кол. 6
 * by the discounts given; испратници and кусоци go out through дневен промет (кол. 7).
 * Invoice and Shopify rows show their own amount in дневен промет for visibility, but
 * only the "Дн. фис. извештај" row per day counts in the totals — the day total from
 * invoices + Shopify, or a manually entered fiscal (Z) report — so nothing is
 * double-counted.
 */
class TradeLedgerController extends Controller implements HasMiddleware
{
    /** Row types whose дневен промет counts in the totals (the rest is per-document detail) */
    private const TURNOVER_TYPES = ['fiscal', 'issue', 'shortage'];

    /** @var array<int, array<int, float>> article VAT rates per user */
    private array $taxRates = [];

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'storeReport', 'updateReport', 'destroyReport',
            ]),
        ];
    }

    public function index(Request $request): Response
    {
        [$from, $to] = $this->resolvePeriod($request);

        $ledger = $this->buildLedger($request->user(), $from, $to);

        return Inertia::render('Reports/TradeLedger/Index', [
            'costCenters' => \App\Models\CostCenter::where('user_id', $request->user()->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'rows' => $ledger['displayRows'],
            'periodTotals' => $ledger['periodTotals'],
            'grandTotals' => $ledger['grandTotals'],
            'reports' => $request->user()->dailyFiscalReports()
                ->whereBetween('date', [$from, $to])
                ->orderByDesc('date')
                ->get(),
            'filters' => [
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ],
        ]);
    }

    public function exportPdf(Request $request, PdfService $pdfService): BinaryFileResponse
    {
        [$from, $to] = $this->resolvePeriod($request);

        $ledger = $this->buildLedger($request->user(), $from, $to);
        $agency = $request->user()->agency;

        $data = [
            'agency' => $agency,
            'authorizedPerson' => trim(($request->user()->first_name ?? '') . ' ' . ($request->user()->last_name ?? '')) ?: $request->user()->name,
            'year' => $to->year,
            'dateFrom' => $from->format('d.m.Y'),
            'dateTo' => $to->format('d.m.Y'),
            'printedAt' => now()->format('d.m.Y H:i'),
            'rows' => $ledger['displayRows'],
            'periodTotals' => $ledger['periodTotals'],
            'grandTotals' => $ledger['grandTotals'],
        ];

        $pdfPath = $pdfService->generateTradeLedgerPdf($data);

        $filename = 'Evidencija_vo_trgovija_' . $from->toDateString() . '_' . $to->toDateString() . '.pdf';

        return response()->download($pdfPath, $filename, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Записник за нивелација for one day — the document behind that day's "НИВ" row in ЕТ.
     * Per sales document and article: the full продажна вредност со ДДВ the goods were
     * carried at, what they were sold for, the difference and the ДДВ contained in it.
     */
    public function levelingPdf(Request $request, string $date, PdfService $pdfService): BinaryFileResponse
    {
        try {
            $day = Carbon::createFromFormat('Y-m-d', $date);
        } catch (\Exception $e) {
            abort(404);
        }

        $user = $request->user();
        $valuation = app(StockValuationService::class);
        $docsMeta = $valuation->documents($user->id);
        $articles = $user->articles()->withTrashed()->get(['id', 'code', 'name', 'unit', 'tax_rate'])->keyBy('id');
        $typeLabels = ['invoice' => 'Фактура', 'shopify' => 'Е-трговија', 'issue' => 'Испратница (промоција)', 'shortage' => 'Кусок'];

        $docs = [];
        foreach ($valuation->eventsBetween($user->id, $day->toDateString(), $day->toDateString()) as $e) {
            if (!in_array($e['doc_type'], StockValuationService::LEVELED_TYPES, true) || abs($e['leveling']) < 0.005) {
                continue;
            }

            $article = $articles->get($e['article_id']);
            $rate = !$valuation->isPayer($user->id, $e['date']) ? 0.0
                : ($e['doc_type'] === 'shopify' ? StockValuationService::RETAIL_VAT : (float) ($article->tax_rate ?? 0));
            $meta = $docsMeta[$e['doc_key']] ?? [];

            $docs[$e['doc_key']] ??= [
                'label' => $typeLabels[$e['doc_type']] . ' ' . ($meta['number'] ?? ''),
                'partner' => $meta['partner'] ?? null,
                'lines' => [],
            ];
            $old = $e['retail_value'];                                   // стара МПЦ × кол.
            $new = round($e['sales_no_tax'] + $e['sales_tax'], 2);       // нова (продадена) МПЦ × кол.
            $vat = fn ($amount) => round($amount * $rate / (100 + $rate), 2); // ДДВ содржан во МПЦ
            $docs[$e['doc_key']]['lines'][] = [
                'code' => $article->code ?? '',
                'name' => $article->name ?? ('#' . $e['article_id']),
                'unit' => $article->unit ?? '',
                'rate' => $rate,
                'quantity' => $e['qty'],
                'old_price' => $e['retail_unit'],
                'old_value' => $old,
                'old_vat' => $vat($old),
                'new_price' => $e['qty'] > 0 ? round($new / $e['qty'], 2) : 0,
                'new_value' => $new,
                'new_vat' => $vat($new),
                'difference' => $e['leveling'],
            ];
        }

        $fields = ['old_value', 'old_vat', 'new_value', 'new_vat', 'difference'];
        $sum = fn (array $lines, string $f) => round(array_sum(array_column($lines, $f)), 2);
        $docs = array_values(array_map(function ($d) use ($sum, $fields) {
            foreach ($fields as $f) {
                $d['totals'][$f] = $sum($d['lines'], $f);
            }
            return $d;
        }, $docs));

        $allLines = array_merge(...array_map(fn ($d) => $d['lines'], $docs ?: [['lines' => []]]));
        $totals = [];
        foreach ($fields as $f) {
            $totals[$f] = $sum($allLines, $f);
        }

        // Разлика меѓу старо и ново ДДВ / стара и нова МПЦ, по даночна стапка
        $byRate = [];
        foreach ($allLines as $l) {
            $r = (string) (float) $l['rate'];
            $byRate[$r] ??= ['rate' => (float) $l['rate'], 'vat_difference' => 0.0, 'price_difference' => 0.0];
            $byRate[$r]['vat_difference'] += $l['new_vat'] - $l['old_vat'];
            $byRate[$r]['price_difference'] += $l['difference'];
        }
        krsort($byRate);
        $byRate = array_values(array_map(fn ($x) => ['rate' => $x['rate'], 'vat_difference' => round($x['vat_difference'], 2), 'price_difference' => round($x['price_difference'], 2)], $byRate));

        $number = $valuation->levelingNumbers($user->id)[$day->toDateString()] ?? '—';

        $pdfPath = $pdfService->generateLevelingPdf([
            'agency' => $user->agency,
            'authorizedPerson' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->name,
            'number' => $number,
            'date' => $day->format('d.m.Y'),
            'printedAt' => now()->format('d.m.Y H:i'),
            'docs' => $docs,
            'totals' => $totals,
            'byRate' => $byRate,
        ]);

        return response()->file($pdfPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Nivelacija_' . str_replace('/', '-', $number) . '.pdf"',
        ])->deleteFileAfterSend(true);
    }

    // --- Manual daily fiscal reports ---

    public function storeReport(Request $request): RedirectResponse
    {
        $report = $request->user()->dailyFiscalReports()->create($this->validateReport($request));
        $this->syncCash($report);

        return back()->with('success', __('toast.fiscal_report_saved'));
    }

    public function updateReport(Request $request, DailyFiscalReport $dailyFiscalReport): RedirectResponse
    {
        abort_if($dailyFiscalReport->user_id !== $request->user()->id, 403);

        $dailyFiscalReport->update($this->validateReport($request));
        $this->syncCash($dailyFiscalReport);

        return back()->with('success', __('toast.fiscal_report_saved'));
    }

    public function destroyReport(Request $request, DailyFiscalReport $dailyFiscalReport): RedirectResponse
    {
        abort_if($dailyFiscalReport->user_id !== $request->user()->id, 403);

        $dailyFiscalReport->delete();

        return back()->with('success', __('toast.fiscal_report_deleted'));
    }

    /**
     * Z-извештај: промет по стапки (18 / 10 / 5 / 0 %) и по начин на плаќање. Вкупниот износ е збирот
     * по стапки; без поделба по стапки се внесува само вкупно (тогаш целиот износ е 18%).
     */
    private function validateReport(Request $request): array
    {
        $v = $request->validate([
            'date' => ['required', 'date'],
            'mode' => ['nullable', 'in:register,day'],
            'report_number' => ['nullable', 'string', 'max:255'],
            'fiscal_device' => ['nullable', 'string', 'max:50'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'gross_18' => ['nullable', 'numeric', 'min:0'],
            'gross_10' => ['nullable', 'numeric', 'min:0'],
            'gross_5' => ['nullable', 'numeric', 'min:0'],
            'gross_0' => ['nullable', 'numeric', 'min:0'],
            'cash' => ['nullable', 'numeric', 'min:0'],
            'card' => ['nullable', 'numeric', 'min:0'],
            'other' => ['nullable', 'numeric', 'min:0'],
            'receipts' => ['nullable', 'integer', 'min:0'],
            'cost_center_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string'],
        ]);
        $locked = $request->user()->agency?->locked_until;
        if ($locked && $v['date'] <= $locked->toDateString()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['date' => __('books.period_locked', ['date' => $locked->format('d.m.Y')])]);
        }
        foreach (['gross_18', 'gross_10', 'gross_5', 'gross_0', 'cash', 'card', 'other'] as $k) {
            $v[$k] = round((float) ($v[$k] ?? 0), 2);
        }
        $split = $v['gross_18'] + $v['gross_10'] + $v['gross_5'] + $v['gross_0'];
        $v['amount'] = $split > 0 ? round($split, 2) : round((float) ($v['amount'] ?? 0), 2);
        if ($v['amount'] <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => __('fiscal.amount_required')]);
        }
        $v['mode'] = $v['mode'] ?? 'register';
        // Плаќањата се внесени делумно: остатокот е готовина
        if ($v['cash'] + $v['card'] + $v['other'] <= 0) {
            $v['cash'] = $v['amount'];
        }
        if (round($v['cash'] + $v['card'] + $v['other'], 2) > $v['amount'] + 0.01) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cash' => __('fiscal.payments_exceed')]);
        }
        $v['cost_center_id'] = !empty($v['cost_center_id']) && \App\Models\CostCenter::where('user_id', $request->user()->id)->whereKey($v['cost_center_id'])->exists()
            ? (int) $v['cost_center_id'] : null;

        return $v;
    }

    /** Готовината од Z-извештајот (каса) е уплатница во благајната — дневен пазар */
    private function syncCash(DailyFiscalReport $report): void
    {
        $entry = $report->cashEntry;
        $cash = $report->mode === 'register' ? (float) $report->cash : 0.0;
        if ($cash < 0.01) {
            $entry?->delete();
            return;
        }
        $attrs = ['date' => $report->date, 'amount' => $cash, 'description' => 'Дневен пазар — Z-извештај ' . ($report->report_number ?: $report->date->format('d.m.Y')), 'category' => 'sales'];
        if ($entry) {
            $entry->update($attrs);
            return;
        }
        $year = $report->date->year;
        $count = \App\Models\CashEntry::where('user_id', $report->user_id)->where('type', 'in')->whereYear('date', $year)->count();
        \App\Models\CashEntry::create($attrs + ['user_id' => $report->user_id, 'number' => 'У-' . ($count + 1) . "/{$year}", 'type' => 'in', 'daily_fiscal_report_id' => $report->id]);
    }

    // --- Ledger building ---

    private function resolvePeriod(Request $request): array
    {
        try {
            $from = $request->filled('date_from')
                ? Carbon::createFromFormat('Y-m-d', $request->date_from)->startOfDay()
                : now()->startOfMonth();
        } catch (\Exception $e) {
            $from = now()->startOfMonth();
        }

        try {
            $to = $request->filled('date_to')
                ? Carbon::createFromFormat('Y-m-d', $request->date_to)->endOfDay()
                : now()->endOfDay();
        } catch (\Exception $e) {
            $to = now()->endOfDay();
        }

        if ($to->lt($from)) {
            $to = $from->copy()->endOfDay();
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }

    /**
     * Build the full ledger from the start of the period's year up to $to so that
     * row numbers and the cumulative "Вкупно" total are correct, then expose only
     * the rows within [$from, $to] for display.
     *
     * Образец ЕТ по продажни цени со ДДВ (Правилник, Сл. весник 51/04, 89/04):
     *  - кол. 5 набавна вредност со ДДВ (ПЛТ кол. 6 + 7) — приеми, почетна, вишоци
     *  - кол. 6 продажна вредност со ДДВ (ПЛТ кол. 10) — приеми, почетна, вишоци, поврати,
     *    the daily нивелација and отпис (кало, крш, растур) as red storno (negative)
     *  - кол. 7 дневен промет — invoices + Shopify per day (or the manual Z report), plus
     *    испратници (промоции, гратис) and кусоци по попис at продажна вредност
     * Залиха по продажни цени = Σ кол. 6 − Σ кол. 7. All values come from
     * StockValuationService so they agree with the accounting reports.
     */
    private function buildLedger($user, Carbon $from, Carbon $to): array
    {
        $yearStart = $from->copy()->startOfYear()->toDateString();
        $toDate = $to->toDateString();
        $valuation = app(StockValuationService::class);

        $rows = collect();

        // 0. Пренос — stock carried over from before the year, at both prices
        $carry = $valuation->balancesBefore($user->id, $yearStart);
        $carryRetail = round(array_sum(array_column($carry, 'retail')), 2);
        if (abs($carryRetail) >= 0.01) {
            $taxRates = $user->articles()->withTrashed()->pluck('tax_rate', 'id');
            // Не-обврзник: набавната вредност веќе го содржи ДДВ
            $carryVat = $valuation->isPayer($user->id, $yearStart);
            $carryPurchase = 0;
            foreach ($carry as $articleId => $bal) {
                $carryPurchase += $bal['value'] * (1 + ($carryVat ? (float) ($taxRates[$articleId] ?? 0) : 0) / 100);
            }
            $date = Carbon::parse($yearStart);
            $rows->push($this->row($date, 'carryover', '—', $date, $carryPurchase, $carryRetail, 0));
        }

        // 1. Documents from the stock replay, one row per document
        $docs = $valuation->documents($user->id);
        $perDoc = [];
        $levelingByDay = [];
        $goodsSalesByDay = [];
        foreach ($valuation->eventsBetween($user->id, $yearStart, $toDate) as $e) {
            // What the sold goods brought in — the rest of the day's turnover is not goods
            if (in_array($e['doc_type'], ['invoice', 'shopify'], true)) {
                $goodsSalesByDay[$e['date']] = ($goodsSalesByDay[$e['date']] ?? 0) + $e['sales_no_tax'] + $e['sales_tax'];
            }
            $key = $e['doc_key'];
            $perDoc[$key] ??= ['type' => $e['doc_type'], 'date' => $e['date'], 'purchase' => 0.0, 'retail' => 0.0, 'sales' => 0.0];
            $perDoc[$key]['sales'] += $e['sales_no_tax'] + $e['sales_tax'];
            $perDoc[$key]['purchase'] += $e['cost_value'] + round($e['cost_value'] * $this->purchaseTaxRate($e, $user) / 100, 2);
            $perDoc[$key]['retail'] += $e['retail_value'];

            if ($e['leveling'] != 0) {
                $levelingByDay[$e['date']] = ($levelingByDay[$e['date']] ?? 0) + $e['leveling'];
            }
        }

        foreach ($perDoc as $key => $d) {
            $date = Carbon::parse($d['date']);
            $number = $docs[$key]['number'] ?? '—';

            match ($d['type']) {
                // Inputs: набавна (кол. 5) and продажна (кол. 6)
                'receipt', 'opening', 'surplus' => $rows->push($this->row($date, $d['type'], $number, $date, $d['purchase'], $d['retail'], 0)),
                // Returned goods go back into stock at продажна вредност
                'return' => $rows->push($this->row($date, 'return', $number, $date, 0, $d['retail'], 0)),
                // Промоции / гратис and кусоци leave the stock through дневен промет
                // Испратници (промоции) and кусоци по набавна вредност + ДДВ; the gap to their
                // продажна вредност is in that day's нивелација
                'issue', 'shortage' => $rows->push($this->row($date, $d['type'], $number, $date, 0, 0, $d['sales'])),
                // Отпис (кало, крш, растур) — црвено сторно во кол. 6 (Правилник)
                'writeoff' => $rows->push($this->row($date, 'writeoff', $number, $date, 0, -$d['retail'], 0)),
                default => null, // invoices and Shopify: shown below by amount
            };
        }

        // 2. Invoices → Фактура. Every invoice that took goods out of stock (all but
        // cancelled/deleted) — the same set as the stock and the accounting reports.
        // Авансната фактура не е промет на стока: стоката излегува со конечната фактура
        $invoices = $user->invoices()
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->where('document_type', '!=', 'advance')
            ->whereBetween('issue_date', [$yearStart, $toDate])
            ->get(['id', 'invoice_number', 'issue_date', 'total']);
        foreach ($invoices as $invoice) {
            $rows->push($this->row($invoice->issue_date, 'invoice', $invoice->invoice_number, $invoice->issue_date, 0, 0, (float) $invoice->total));
        }
        $invoiceByDay = $invoices->groupBy(fn ($i) => $i->issue_date->toDateString())->map(fn ($g) => $g->sum('total'));

        // 3. Shopify → one row per day, by the Macedonian calendar day of the order
        $shopifyByDay = $user->shopifyOrders()
            ->whereBetween('ordered_at', StockValuationService::dayRange($yearStart, $toDate))
            ->get(['ordered_at', 'total_price'])
            ->groupBy(fn ($o) => StockValuationService::localDate($o->getRawOriginal('ordered_at')))
            ->map(fn ($g) => $g->sum('total_price'))
            ->sortKeys();
        foreach ($shopifyByDay as $day => $total) {
            $date = Carbon::parse($day);
            if ((float) $total > 0) {
                $rows->push($this->row($date, 'shopify', '—', $date, 0, 0, (float) $total));
            }
        }

        // 4. Нивелација — daily difference between full продажна and actual sale price,
        // numbered 1/2026, 2/2026, … like the записник behind it
        $levelingNumbers = $valuation->levelingNumbers($user->id);
        foreach ($levelingByDay as $day => $amount) {
            if (abs($amount) >= 0.01) {
                $date = Carbon::parse($day);
                $rows->push($this->row($date, 'leveling', 'НИВ ' . ($levelingNumbers[$day] ?? $date->format('d.m.Y')), $date, 0, $amount, 0));
            }
        }

        // 5. Дневен промет → Дн. фис. извештај. Z-извештај „каса“ се додава на фактурите и е-трговијата;
        // Z-извештај „цел ден“ (стар начин) го заменува автоматскиот промет на денот.
        $reports = $user->dailyFiscalReports()->whereBetween('date', [$yearStart, $toDate])->get();
        $manualByDay = $reports->where('mode', 'day')->keyBy(fn ($r) => $r->date->toDateString());
        $registerByDay = $reports->where('mode', 'register')->groupBy(fn ($r) => $r->date->toDateString());

        $days = collect($invoiceByDay->keys())
            ->merge($shopifyByDay->keys())
            ->merge($manualByDay->keys())
            ->merge($registerByDay->keys())
            ->unique();

        foreach ($days as $day) {
            $date = Carbon::parse($day);
            foreach ($registerByDay->get($day, collect()) as $z) {
                $rows->push($this->row($date, 'register', 'Z ' . ($z->report_number ?: '—'), $date, 0, 0, (float) $z->amount));
            }
            $register = 0.0;
            if ($manualByDay->has($day)) {
                $report = $manualByDay->get($day);
                $turnover = (float) $report->amount;
                $row = $this->row($date, 'fiscal', $report->report_number ?: '—', $date, 0, 0, $turnover);
            } else {
                $register = (float) $registerByDay->get($day, collect())->sum('amount');
                $turnover = (float) ($invoiceByDay[$day] ?? 0) + (float) ($shopifyByDay[$day] ?? 0) + $register;
                if (abs($turnover) < 0.005) {
                    continue;
                }
                $row = $this->row($date, 'fiscal', '—', $date, 0, 0, $turnover);
            }
            // Part of the turnover that is not goods out of stock: Shopify shipping, services
            // and other invoice lines without a stock article. It lowers кол. 7 but nothing
            // left the лагер for it, so the accountant sees it separately. The register's
            // Z reports are left out — they are the shop's own goods sales.
            $row['non_goods'] = round($turnover - $register - ($goodsSalesByDay[$day] ?? 0), 2);
            $rows->push($row);
        }

        // Sort: by booking date; inputs, then outputs, sales documents, нивелација, day total
        $typeOrder = [
            'carryover' => 0, 'opening' => 1, 'receipt' => 2, 'surplus' => 3, 'return' => 4,
            'issue' => 5, 'shortage' => 6, 'writeoff' => 6, 'invoice' => 7, 'shopify' => 8, 'register' => 8, 'leveling' => 9, 'fiscal' => 10,
        ];
        $sorted = $rows->sort(function ($a, $b) use ($typeOrder) {
            $cmp = $a['_sortDate'] <=> $b['_sortDate'];
            if ($cmp !== 0) return $cmp;
            return $typeOrder[$a['type']] <=> $typeOrder[$b['type']];
        })->values();

        // Running number across the whole year-to-date set
        $sorted = $sorted->map(function ($row, $i) {
            $row['row_no'] = $i + 1;
            return $row;
        });

        $displayRows = $sorted->filter(fn ($r) => $r['_sortDate'] >= $from->toDateString())->values();

        return [
            'displayRows' => $displayRows->map(fn ($r) => collect($r)->except('_sortDate'))->values(),
            'periodTotals' => $this->sumRows($displayRows),
            'grandTotals' => $this->sumRows($sorted),
        ];
    }

    /**
     * ДДВ on the purchase value (ПЛТ кол. 7): the receipt line's own rate, otherwise the article's.
     */
    private function purchaseTaxRate(array $event, $user): float
    {
        // Не-обврзник: набавната цена веќе го содржи ДДВ од добавувачот
        if (!app(StockValuationService::class)->isPayer($user->id, $event['date'])) {
            return 0.0;
        }
        if ($event['doc_type'] === 'receipt') {
            return (float) $event['tax_rate'];
        }

        $this->taxRates[$user->id] ??= $user->articles()->withTrashed()->pluck('tax_rate', 'id')->all();

        return (float) ($this->taxRates[$user->id][$event['article_id']] ?? 0);
    }

    private function row(Carbon $bookingDate, string $type, ?string $number, Carbon $docDate, float $purchase, float $sales, float $turnover): array
    {
        return [
            'type' => $type,
            '_sortDate' => $bookingDate->toDateString(),
            'date_iso' => $bookingDate->toDateString(),
            'booking_date' => $bookingDate->format('d.m.Y'),
            'doc_number' => $number ?? '',
            'doc_date' => $docDate->format('d.m.Y'),
            'purchase_value' => round($purchase, 2),
            'sales_value' => round($sales, 2),
            'daily_turnover' => round($turnover, 2),
        ];
    }

    private function sumRows($rows): array
    {
        return [
            // Дневен промет broken down: real turnover / испратници / кусоци
            'turnover_sales' => round($rows->where('type', 'fiscal')->sum('daily_turnover'), 2),
            'turnover_non_goods' => round($rows->where('type', 'fiscal')->sum('non_goods'), 2),
            'turnover_issues' => round($rows->where('type', 'issue')->sum('daily_turnover'), 2),
            'turnover_shortages' => round($rows->where('type', 'shortage')->sum('daily_turnover'), 2),
            'purchase_value' => round($rows->sum('purchase_value'), 2),
            'sales_value' => round($rows->sum('sales_value'), 2),
            // Invoice rows also carry their own amount in daily_turnover (for display,
            // so you can see each invoice's contribution) — only the "fiscal" row per
            // day is the real day total, so that's the only type summed here to avoid
            // double-counting the same money twice. Испратници and кусоци carry their
            // own продажна вредност in this column (goods out without payment).
            'daily_turnover' => round($rows->whereIn('type', self::TURNOVER_TYPES)->sum('daily_turnover'), 2),
        ];
    }
}
