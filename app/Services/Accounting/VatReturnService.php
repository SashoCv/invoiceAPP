<?php

namespace App\Services\Accounting;

use App\Models\IncomingInvoice;
use App\Models\User;
use App\Models\VatReturn;
use App\Services\CurrencyConverter;
use App\Services\StockValuationService;
use Carbon\Carbon;

/**
 * ДДВ-04 за даночен период, по упатството на УЈП:
 *  1/2, 3/4, 5/6  оданочив промет 18 / 10 / 5 % (основа без ДДВ / ДДВ) — фактури, е-трговија, бесплатен промет
 *  7              извоз (фактури до странски купувачи)
 *  11             промет во земјата со пренесување на даночна обврска (чл. 32-а: градежни услуги, отпад)
 *  12–15          примен промет од странски обврзници 18 / 10 % — ДДВ го пресметува примателот (reverse charge)
 *  16–19          примен промет во земјата по чл. 32-а, 18 / 10 % — ДДВ го пресметува примателот
 *  20             вкупен ДДВ = 2 + 4 + 6 + 13 + 15 + 17 + 19
 *  21/22          влезен промет и претходен ДДВ (домашни влезни фактури)
 *  23/24          влезен промет каде ДДВ го пресметува примателот (истите услуги од странство)
 *  25/26          влезен промет во земјата каде ДДВ го пресметува примателот (чл. 32-а)
 * Авансните фактури се оданочуваат при наплата; конечната фактура го одбива веќе оданочениот аванс.
 * Книжните одобренија и сторно фактурите го намалуваат прометот во периодот кога се издадени.
 * Z-извештаите од фискалниот апарат влегуваат по стапки.
 *  27/28          увоз и ДДВ платен при увоз (рачно, од царинските декларации)
 *  29             претходни даноци за одбивање = 22 + 24 + 26 + 28
 *  30             останати даноци / исправки (рачно, со образложение)
 *  31             долг (+) или побарување (−) = 20 − 29 + 30
 * Плус Книга на излезни фактури (КИФ) и Книга на влезни фактури (КУФ) за прилогот.
 */
class VatReturnService
{
    private CurrencyConverter $fx;

    public function __construct(private StockValuationService $valuation)
    {
        $this->fx = new CurrencyConverter();
    }

    public function compute(User $user, string $from, string $to, array $manual = []): array
    {
        $agency = $user->agency;
        $sales = [];     // КИФ
        $purchases = []; // КУФ
        $warnings = [];
        $f = array_fill_keys(range(1, 32), 0.0);
        $payer = fn ($d) => VatService::isPayerOn($agency, $d);

        // --- Излезни фактури, по стапка од ставките. Книжните одобренија и сторно имаат негативни
        // ставки (го намалуваат прометот во периодот кога се издадени); авансните фактури се оданочуваат
        // при наплатата, па во конечната фактура се одбива веќе оданочениот аванс.
        $invoices = $user->invoices()->with(['items', 'client', 'advances.advanceInvoice.items'])->whereNotIn('status', ['cancelled', 'draft'])
            ->whereBetween('issue_date', [$from, $to])->orderBy('issue_date')->orderBy('id')->get();
        foreach ($invoices as $inv) {
            $date = $inv->issue_date->toDateString();
            if (!$payer($date)) {
                continue;
            }
            $rate = $this->rateFn($inv->currency, $date);
            $byRate = $this->byRate($inv->items, $rate);
            foreach ($inv->advances as $a) {
                $adv = $a->advanceInvoice;
                if (!$adv || (float) $adv->total == 0.0) {
                    continue;
                }
                $share = $a->amount / (float) $adv->total;
                foreach ($this->byRate($adv->items, $this->rateFn($adv->currency, $adv->issue_date->toDateString())) as $r => $v) {
                    $byRate[$r]['base'] = ($byRate[$r]['base'] ?? 0) - round($v['base'] * $share, 2);
                    $byRate[$r]['tax'] = ($byRate[$r]['tax'] ?? 0) - round($v['tax'] * $share, 2);
                }
            }
            $foreign = (bool) $inv->client?->is_foreign;
            $reverse = $inv->isReverseCharge();
            foreach ($byRate as $r => $v) {
                $field = match (true) {
                    // Странство: извоз на добра (7) или услуга со место на промет во странство (10)
                    $foreign => \App\Models\Invoice::EXEMPTIONS[$inv->vat_exemption ?: 'export_goods'][0],
                    $reverse => 11, // пренесување на даночна обврска (чл. 32-а): само основата
                    default => $this->fieldForRate((float) $r),
                };
                $this->add($f, $field, $v['base'], $foreign || $reverse ? 0 : $v['tax']);
                if ($field === 9 && (float) $r === 0.0) {
                    $warnings['zero_rate'] = __('vat04.warning_zero_rate');
                }
            }
            $sales[] = [
                'date' => $date, 'document' => $inv->documentLabel() . ' ' . $inv->invoice_number, 'partner' => $inv->client?->company ?: $inv->client?->name,
                'tax_number' => $inv->client?->tax_number, 'base' => round(array_sum(array_column($byRate, 'base')), 2),
                'tax' => $foreign || $reverse ? 0 : round(array_sum(array_column($byRate, 'tax')), 2), 'total' => round((float) $inv->total * $rate, 2),
                'rates' => array_keys($byRate), 'export' => $foreign, 'reverse_charge' => $reverse, 'document_type' => $inv->document_type,
                'advance' => round((float) $inv->advances->sum('amount') * $rate, 2),
            ];
        }

        // Примени уплати од купувачи без фактура: ако се аванси, ДДВ се должи при наплатата
        $unbilled = \App\Models\BankTransaction::where('user_id', $user->id)->where('type', 'income')->whereBetween('date', [$from, $to])
            ->whereIn('match_status', ['unmatched', 'suggested'])->whereNotNull('client_id')
            ->where(fn ($q) => $q->whereNull('category')->orWhereNotIn('category', ['card_settlement', 'transfer', 'loan', 'owner']))
            ->whereDoesntHave('allocations')->get(['amount']);
        if ($unbilled->isNotEmpty()) {
            $warnings['advances'] = __('vat04.warning_advances', ['count' => $unbilled->count(), 'amount' => number_format((float) $unbilled->sum('amount'), 2, ',', '.')]);
        }

        // --- Е-трговија (готовина / картички, без фактура): збирно по ден, 18%
        $shipping = 0.0;
        $days = [];
        foreach ($user->shopifyOrders()->whereBetween('ordered_at', StockValuationService::dayRange($from, $to))->get(['ordered_at', 'total_price', 'subtotal_price', 'total_tax']) as $o) {
            $day = StockValuationService::localDate($o->getRawOriginal('ordered_at'));
            if (!$payer($day)) {
                continue;
            }
            $days[$day]['base'] = ($days[$day]['base'] ?? 0) + (float) $o->subtotal_price - (float) $o->total_tax;
            $days[$day]['tax'] = ($days[$day]['tax'] ?? 0) + (float) $o->total_tax;
            $days[$day]['total'] = ($days[$day]['total'] ?? 0) + (float) $o->total_price;
            $shipping += max(0, (float) $o->total_price - (float) $o->subtotal_price);
        }
        ksort($days);
        foreach ($days as $day => $v) {
            $this->add($f, 1, $v['base'], $v['tax']);
            $sales[] = ['date' => $day, 'document' => 'Е-трговија (дневен промет)', 'partner' => null, 'tax_number' => null,
                'base' => round($v['base'], 2), 'tax' => round($v['tax'], 2), 'total' => round($v['total'], 2), 'rates' => ['18'], 'export' => false];
        }
        if ($shipping > 0.5) {
            $warnings['shipping'] = __('vat04.warning_shipping', ['amount' => number_format($shipping, 2, ',', '.')]);
        }

        // --- Фискален апарат: Z-извештаи на касата, по стапки
        foreach ($user->dailyFiscalReports()->where('mode', 'register')->whereBetween('date', [$from, $to])->orderBy('date')->get() as $z) {
            $day = $z->date->toDateString();
            if (!$payer($day)) {
                continue;
            }
            $rows = $z->byRate();
            foreach ($rows as $r => $v) {
                $this->add($f, $r > 0 ? $this->fieldForRate((float) $r) : 9, $v['base'], $v['tax']);
            }
            $sales[] = ['date' => $day, 'document' => 'Z-извештај ' . ($z->report_number ?: ''), 'partner' => null, 'tax_number' => null,
                'base' => round(array_sum(array_column($rows, 'base')), 2), 'tax' => round(array_sum(array_column($rows, 'tax')), 2),
                'total' => round(array_sum(array_column($rows, 'gross')), 2), 'rates' => array_map('strval', array_keys($rows)), 'export' => false];
        }

        // --- Бесплатен промет (испратници за промоција): ДДВ на набавната вредност
        $issues = [];
        foreach ($this->valuation->eventsBetween($user->id, $from, $to) as $e) {
            if ($e['doc_type'] === 'issue' && $payer($e['date'])) {
                $r = (float) $e['tax_rate'];
                $issues[$e['doc_key']]['date'] = $e['date'];
                $issues[$e['doc_key']]['rate'] = $r;
                $issues[$e['doc_key']]['base'] = ($issues[$e['doc_key']]['base'] ?? 0) + $e['cost_value'];
            }
        }
        $docs = $issues ? $this->valuation->documents($user->id) : [];
        foreach ($issues as $key => $v) {
            $tax = round($v['base'] * $v['rate'] / 100, 2);
            $this->add($f, $this->fieldForRate($v['rate']), $v['base'], $tax);
            $sales[] = ['date' => $v['date'], 'document' => 'Испратница ' . ($docs[$key]['number'] ?? ''), 'partner' => $docs[$key]['partner'] ?? null, 'tax_number' => null,
                'base' => round($v['base'], 2), 'tax' => $tax, 'total' => round($v['base'] + $tax, 2), 'rates' => [(string) $v['rate']], 'export' => false];
        }

        // --- Влезни фактури (книжно одобрение од добавувач е со негативен износ)
        foreach (IncomingInvoice::where('user_id', $user->id)->with(['items', 'client'])->whereBetween('date', [$from, $to])->orderBy('date')->get() as $inv) {
            $date = $inv->date->toDateString();
            if (!$payer($date)) {
                continue;
            }
            $rate = $this->rateFn($inv->currency ?: 'MKD', $date);
            $total = round((float) $inv->amount * $rate, 2);
            $foreign = (bool) $inv->client?->is_foreign;
            $row = ['date' => $date, 'document' => $inv->invoice_number, 'partner' => $inv->client?->company ?: $inv->supplier_name, 'tax_number' => $inv->client?->tax_number];
            if ($foreign || $inv->isReverseCharge()) {
                // ДДВ го пресметува примателот: од странски обврзник (12–15 / 23–24) или во земјата
                // по чл. 32-а (16–19 / 25–26) — истовремено обврска и претходен данок
                $vatRate = (float) ($inv->reverse_charge_rate ?: 18);
                $tax = round($total * $vatRate / 100, 2);
                $high = $vatRate >= 17.5;
                $this->add($f, $foreign ? ($high ? 12 : 14) : ($high ? 16 : 18), $total, $tax);
                $this->add($f, $foreign ? 23 : 25, $total, $tax);
                $purchases[] = $row + ['base' => $total, 'tax' => $tax, 'total' => $total, 'reverse_charge' => true];
                continue;
            }
            $tax = round((float) $inv->items->sum('tax_amount') * $rate, 2);
            $this->add($f, 21, $total - $tax, $tax);
            $purchases[] = $row + ['base' => round($total - $tax, 2), 'tax' => $tax, 'total' => $total, 'reverse_charge' => false];
            if (!$inv->client?->tax_number) {
                $warnings['missing_tax_number'] = __('vat04.warning_missing_tax_number');
            }
        }

        // --- Рачни полиња: увоз (27/28), поле 30, отстапување 32
        foreach ([27, 28, 30, 32] as $k) {
            if (isset($manual[$k]) && $manual[$k] !== '') {
                $f[$k] = round((float) $manual[$k], 2);
            }
        }

        $f[20] = round($f[2] + $f[4] + $f[6] + $f[13] + $f[15] + $f[17] + $f[19], 2);
        $f[29] = round($f[22] + $f[24] + $f[26] + $f[28], 2);
        $f[31] = round($f[20] - $f[29] + $f[30], 2);
        $f = array_map(fn ($v) => round($v, 2), $f);

        if ($this->missingRates) {
            $warnings['missing_rates'] = __('vat04.warning_missing_rates', ['dates' => implode(', ', array_slice(array_values($this->missingRates), 0, 5))]);
            $this->missingRates = [];
        }

        return ['fields' => $f, 'sales' => $sales, 'purchases' => $purchases, 'warnings' => array_values($warnings)];
    }

    /** Periods of the company in a year with their returns (status) */
    public function periods(User $user, int $year): array
    {
        $agency = $user->agency;
        $kind = $agency?->vat_period ?: 'quarterly';
        $saved = VatReturn::where('user_id', $user->id)->whereYear('period_from', $year)->get()->keyBy(fn ($r) => $r->period_from->toDateString());
        $out = [];
        $cursor = Carbon::create($year, 1, 1);
        while ($cursor->year === $year) {
            [$start, $end, $label, $due] = VatService::periodFor($kind, $cursor);
            $r = $saved->get($start->toDateString());
            $out[] = [
                'from' => $start->toDateString(), 'to' => $end->toDateString(), 'label' => $label, 'due' => $due->toDateString(),
                'status' => $r?->status ?? 'open', 'submitted_at' => $r?->submitted_at?->toDateString(),
                'amount' => $r?->fields[31] ?? null, 'before_registration' => $agency?->vat_registered_from && $end->lt($agency->vat_registered_from),
            ];
            $cursor = $end->copy()->addDay();
        }

        return $out;
    }

    /** Основа и ДДВ по стапка од ставките на фактура, во денари */
    private function byRate($items, float $fx): array
    {
        $byRate = [];
        foreach ($items as $it) {
            $base = round(StockValuationService::invoiceLineBase((float) $it->quantity, (float) $it->unit_price, (float) $it->discount, (float) ($it->additional_discount ?? 0)) * $fx, 2);
            $r = (string) (float) $it->tax_rate;
            $byRate[$r]['base'] = ($byRate[$r]['base'] ?? 0) + $base;
            $byRate[$r]['tax'] = ($byRate[$r]['tax'] ?? 0) + round((float) $it->tax_amount * $fx, 2);
        }

        return $byRate;
    }

    private function fieldForRate(float $rate): int
    {
        return match (true) {
            $rate >= 17.5 => 1,
            $rate >= 9.5 => 3,
            $rate >= 4.5 => 5,
            default => 9, // промет без ДДВ — проверете дали е ослободен
        };
    }

    private function add(array &$f, int $field, float $base, float $tax): void
    {
        $f[$field] += $base;
        if (in_array($field, [1, 3, 5, 12, 14, 16, 18, 21, 23, 25], true)) {
            $f[$field + 1] += $tax;
        }
    }

    /** @var array<string, string> валути и датуми без курс на НБРМ */
    private array $missingRates = [];

    private function rateFn(string $currency, string $date): float
    {
        if ($currency === 'MKD') {
            return 1.0;
        }
        $rate = $this->fx->getRate($currency, $date);
        if (!$rate) {
            // Без курс износот би останал во девизи — пријавата мора да се провери
            $this->missingRates[$currency . $date] = $currency . ' ' . \Carbon\Carbon::parse($date)->format('d.m.Y');
            return 1.0;
        }

        return (float) $rate;
    }
}
