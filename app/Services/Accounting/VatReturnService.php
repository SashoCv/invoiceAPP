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
 *  12/13          примени услуги од странство — ДДВ го пресметува примателот (reverse charge)
 *  20             вкупен ДДВ = 2 + 4 + 6 + 13 + 15 + 17 + 19
 *  21/22          влезен промет и претходен ДДВ (домашни влезни фактури)
 *  23/24          влезен промет каде ДДВ го пресметува примателот (истите услуги од странство)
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

        // --- Излезни фактури, по стапка од ставките
        foreach ($user->invoices()->with(['items', 'client'])->where('status', '!=', 'cancelled')->whereBetween('issue_date', [$from, $to])->orderBy('issue_date')->get() as $inv) {
            $date = $inv->issue_date->toDateString();
            if (!$payer($date)) {
                continue;
            }
            $rate = $this->rateFn($inv->currency, $date);
            $byRate = [];
            foreach ($inv->items as $it) {
                $base = round(\App\Services\StockValuationService::invoiceLineBase((float) $it->quantity, (float) $it->unit_price, (float) $it->discount, (float) ($it->additional_discount ?? 0)) * $rate, 2);
                $r = (string) (float) $it->tax_rate;
                $byRate[$r]['base'] = ($byRate[$r]['base'] ?? 0) + $base;
                $byRate[$r]['tax'] = ($byRate[$r]['tax'] ?? 0) + round((float) $it->tax_amount * $rate, 2);
            }
            $foreign = (bool) $inv->client?->is_foreign;
            foreach ($byRate as $r => $v) {
                $field = $foreign ? 7 : $this->fieldForRate((float) $r);
                $this->add($f, $field, $v['base'], $foreign ? 0 : $v['tax']);
                if ($field === 9 && !$foreign && (float) $r === 0.0) {
                    $warnings['zero_rate'] = __('vat04.warning_zero_rate');
                }
            }
            $sales[] = [
                'date' => $date, 'document' => 'Фактура ' . $inv->invoice_number, 'partner' => $inv->client?->company ?: $inv->client?->name,
                'tax_number' => $inv->client?->tax_number, 'base' => round(array_sum(array_column($byRate, 'base')), 2),
                'tax' => $foreign ? 0 : round(array_sum(array_column($byRate, 'tax')), 2), 'total' => round((float) $inv->total * $rate, 2),
                'rates' => array_keys($byRate), 'export' => $foreign,
            ];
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

        // --- Бесплатен промет (испратници за промоција): ДДВ на набавната вредност
        $issues = [];
        foreach ($this->valuation->eventsBetween($user->id, $from, $to) as $e) {
            if ($e['doc_type'] === 'issue' && $payer($e['date'])) {
                $r = (float) ($e['tax_rate'] ?? 18);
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

        // --- Влезни фактури
        foreach (IncomingInvoice::where('user_id', $user->id)->with(['items', 'client'])->whereBetween('date', [$from, $to])->orderBy('date')->get() as $inv) {
            $date = $inv->date->toDateString();
            if (!$payer($date)) {
                continue;
            }
            $rate = $this->rateFn($inv->currency ?: 'MKD', $date);
            $total = round((float) $inv->amount * $rate, 2);
            $foreign = (bool) $inv->client?->is_foreign;
            if ($foreign) {
                // Услуга од странски даночен обврзник: ДДВ го пресметува примателот (12/13 и 23/24)
                $tax = round($total * 0.18, 2);
                $this->add($f, 12, $total, $tax);
                $this->add($f, 23, $total, $tax);
                $purchases[] = ['date' => $date, 'document' => $inv->invoice_number, 'partner' => $inv->client?->company ?: $inv->supplier_name,
                    'tax_number' => $inv->client?->tax_number, 'base' => $total, 'tax' => $tax, 'total' => $total, 'reverse_charge' => true];
                continue;
            }
            $tax = round((float) $inv->items->sum('tax_amount') * $rate, 2);
            $this->add($f, 21, $total - $tax, $tax);
            $purchases[] = ['date' => $date, 'document' => $inv->invoice_number, 'partner' => $inv->client?->company ?: $inv->supplier_name,
                'tax_number' => $inv->client?->tax_number, 'base' => round($total - $tax, 2), 'tax' => $tax, 'total' => $total, 'reverse_charge' => false];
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

    private function rateFn(string $currency, string $date): float
    {
        return $currency === 'MKD' ? 1.0 : (float) ($this->fx->getRate($currency, $date) ?? 1);
    }
}
