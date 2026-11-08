<?php

namespace App\Services\Accounting;

use App\Models\Agency;
use App\Models\User;
use App\Services\CurrencyConverter;
use App\Services\StockValuationService;
use Carbon\Carbon;

/**
 * ДДВ статус на фирмата и праг за регистрација (Закон за ДДВ; УЈП брошура
 * „Регистрација, пријавување и плаќање на ДДВ“, образец ДДВ-01):
 *  - задолжителна регистрација кога вкупниот промет (со ДДВ) во годината надмине 2.000.000 ден.;
 *  - ДДВ-01 до 15-ти во месецот по месецот кога е надминат; обврзник од 1-ви во тој месец;
 *  - промет над прагот минатата година → ДДВ-01 до 15 јануари;
 *  - даночен период: месечен над 25.000.000 ден. промет минатата година, инаку тромесечен;
 *    ДДВ-04 до 25-ти по истекот на периодот.
 */
class VatService
{
    public const THRESHOLD = 2_000_000;
    public const MONTHLY_PERIOD_THRESHOLD = 25_000_000;
    public const WARN_AT = [0.8, 0.95];

    /** Is the company a VAT payer on this date? (status changes on the registration date) */
    public static function isPayerOn(?Agency $agency, $date): bool
    {
        if (!$agency) {
            return true;
        }
        if ($agency->vat_status === 'non_payer') {
            return false;
        }
        // Registered during the business — before the registration date it was not a payer
        return !$agency->vat_registered_from
            || Carbon::parse($date)->startOfDay()->gte($agency->vat_registered_from->copy()->startOfDay());
    }

    /**
     * Вкупен промет by document, in date order: invoices (gross, in MKD) and Shopify orders;
     * a day with a manually entered fiscal (Z) report counts that report instead —
     * the same daily turnover as Образец ЕТ.
     *
     * @return array<int, array{date: string, amount: float, label: string, url: ?string}>
     */
    public function turnoverDocuments(User $user, string $from, string $to): array
    {
        $converter = new CurrencyConverter();
        $docs = [];

        // Услуги кон странски даночни обврзници со место на промет во странство (чл. 14) не се промет
        // во земјава и НЕ влегуваат во прагот од 2.000.000 ден. (УЈП). Извозот на добра (чл. 24) е
        // ослободен промет со право на одбивка и останува во прагот.
        foreach ($user->invoices()->whereNotIn('status', ['cancelled', 'draft'])->whereBetween('issue_date', [$from, $to])
            ->where(fn ($q) => $q->whereNull('vat_exemption')->orWhere('vat_exemption', '!=', 'foreign_services'))
            ->get(['id', 'invoice_number', 'issue_date', 'total', 'currency']) as $i) {
            $amount = $i->currency === 'MKD' ? (float) $i->total : $converter->convert((float) $i->total, $i->currency, 'MKD', $i->issue_date);
            $docs[] = ['date' => $i->issue_date->toDateString(), 'amount' => $amount, 'label' => __('vat.doc_invoice', ['number' => $i->invoice_number]), 'url' => "/invoices/{$i->id}"];
        }

        foreach ($user->shopifyOrders()->whereBetween('ordered_at', StockValuationService::dayRange($from, $to))
            ->get(['id', 'order_number', 'ordered_at', 'total_price']) as $o) {
            $raw = $o->getRawOriginal('ordered_at');
            $docs[] = ['date' => StockValuationService::localDate($raw), 'amount' => (float) $o->total_price, 'label' => 'Shopify ' . $o->order_number, 'url' => "/shopify/orders/{$o->id}", 'at' => $raw];
        }

        $reports = $user->dailyFiscalReports()->whereBetween('date', [$from, $to])->get();
        // Z-извештај на касата е посебен промет; Z-извештај „цел ден“ го заменува прометот на денот
        foreach ($reports->where('mode', 'register') as $r) {
            $docs[] = ['date' => $r->date->toDateString(), 'amount' => (float) $r->amount, 'label' => __('vat.doc_fiscal', ['number' => $r->report_number ?: $r->date->format('d.m.Y')]), 'url' => '/trade-ledger'];
        }
        $manual = $reports->where('mode', 'day')->keyBy(fn ($r) => $r->date->toDateString());
        if ($manual->isNotEmpty()) {
            $docs = array_values(array_filter($docs, fn ($d) => !$manual->has($d['date'])));
            foreach ($manual as $day => $r) {
                $docs[] = ['date' => $day, 'amount' => (float) $r->amount, 'label' => __('vat.doc_fiscal', ['number' => $r->report_number ?: $day]), 'url' => '/trade-ledger'];
            }
        }

        usort($docs, fn ($a, $b) => [$a['date'], $a['at'] ?? ''] <=> [$b['date'], $b['at'] ?? '']);

        return $docs;
    }

    public function yearTurnover(User $user, int $year, ?string $upTo = null): float
    {
        $to = $upTo ?? "{$year}-12-31";
        return round(array_sum(array_column($this->turnoverDocuments($user, "{$year}-01-01", $to), 'amount')), 2);
    }

    /**
     * Мерач на прагот за не-обврзник: промет оваа година, кога и со кој документ е надминат
     * прагот, од кога е обврзник и рокот за ДДВ-01.
     */
    /** Приливи (денари) од изводи што не се поврзани со фактура ниту означени како заем / сопственик / пренос / Shopify исплата */
    public function unbilledReceipts(User $user, string $from, string $to): array
    {
        $q = \App\Models\BankTransaction::where('user_id', $user->id)->where('type', 'income')->whereBetween('date', [$from, $to])
            ->where('match_status', '!=', 'ignored')->whereRaw("COALESCE(currency, 'MKD') = 'MKD'")
            ->where(fn ($q) => $q->whereNull('category')->orWhereNotIn('category', ['loan', 'owner', 'transfer', 'card_settlement']))
            ->whereNull('document_path')->whereDoesntHave('allocations');

        return ['count' => (clone $q)->count(), 'amount' => round((float) $q->sum('amount'), 2)];
    }

    public function threshold(User $user, ?Carbon $today = null): array
    {
        $today ??= now();
        $year = $today->year;
        $docs = $this->turnoverDocuments($user, "{$year}-01-01", $today->toDateString());

        $sum = 0.0;
        $crossed = null;
        foreach ($docs as $d) {
            $sum += $d['amount'];
            if (!$crossed && $sum > self::THRESHOLD) {
                $crossed = $d + ['cumulative' => round($sum, 2)];
            }
        }

        $previous = $this->yearTurnover($user, $year - 1);
        $result = [
            'year' => $year,
            'turnover' => round($sum, 2),
            'threshold' => self::THRESHOLD,
            'percent' => round($sum / self::THRESHOLD * 100, 1),
            'level' => 'ok',
            'previous_year' => $year - 1,
            'previous_turnover' => $previous,
            'crossed' => null,
            // Уплати од изводи без фактура: не се во прагот додека не се издаде фактура — но се промет
            'unbilled' => $this->unbilledReceipts($user, "{$year}-01-01", $today->toDateString()),
        ];

        foreach (self::WARN_AT as $i => $share) {
            if ($sum >= self::THRESHOLD * $share) {
                $result['level'] = $i === 0 ? 'warning' : 'danger';
            }
        }

        if ($crossed) {
            $at = Carbon::parse($crossed['date']);
            $deadline = $at->copy()->startOfMonth()->addMonth()->day(15);
            $result['level'] = 'crossed';
            $result['crossed'] = [
                'date' => $crossed['date'],
                'document' => $crossed['label'],
                'url' => $crossed['url'],
                'cumulative' => $crossed['cumulative'],
                'liable_from' => $at->copy()->startOfMonth()->addMonth()->toDateString(),
                'deadline' => $deadline->toDateString(),
                'days_left' => (int) $today->copy()->startOfDay()->diffInDays($deadline, false),
                'basis' => 'during_year',
            ];
        } elseif ($previous > self::THRESHOLD) {
            // Last year over the threshold → register by 15 January
            $deadline = Carbon::create($year, 1, 15);
            $result['level'] = 'crossed';
            $result['crossed'] = [
                'date' => ($year - 1) . '-12-31',
                'document' => __('vat.previous_year_turnover', ['year' => $year - 1]),
                'url' => null,
                'cumulative' => $previous,
                'liable_from' => "{$year}-01-01",
                'deadline' => $deadline->toDateString(),
                'days_left' => (int) $today->copy()->startOfDay()->diffInDays($deadline, false),
                'basis' => 'previous_year',
            ];
        }

        return $result;
    }

    /** ДДВ период што го содржи датумот: [почеток, крај, ознака, рок за ДДВ-04] */
    public static function periodFor(string $vatPeriod, Carbon $date): array
    {
        if ($vatPeriod === 'monthly') {
            $start = $date->copy()->startOfMonth();
            $end = $date->copy()->endOfMonth();
            $label = $start->format('m.Y');
        } else {
            $start = $date->copy()->firstOfQuarter();
            $end = $date->copy()->lastOfQuarter();
            $label = 'Q' . $start->quarter . ' ' . $start->year;
        }

        return [$start, $end, $label, $end->copy()->addDays(25)];
    }

    /** The last closed period whose ДДВ-04 is still due (or the current one when none is pending) */
    public static function nextReturn(Agency $agency, Carbon $today): array
    {
        [$start, $end, $label, $due] = self::periodFor($agency->vat_period ?: 'quarterly', $today->copy()->startOfMonth()->subDay());
        if ($today->gt($due)) {
            [$start, $end, $label, $due] = self::periodFor($agency->vat_period ?: 'quarterly', $today);
        }
        // A period before registration has no return
        if ($agency->vat_registered_from && $end->lt($agency->vat_registered_from)) {
            [$start, $end, $label, $due] = self::periodFor($agency->vat_period ?: 'quarterly', $agency->vat_registered_from->copy());
        }

        return ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'label' => $label, 'due' => $due->toDateString(),
            'days_left' => (int) $today->copy()->startOfDay()->diffInDays($due, false)];
    }
}
