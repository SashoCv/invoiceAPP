<?php

namespace App\Services\Bank;

use App\Models\BankTransaction;
use App\Models\Client;
use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Models\PddCalculation;
use App\Services\Accounting\PaymentService;
use Illuminate\Support\Collection;

/**
 * Автоматско поврзување на ставка од извод со документ:
 *  приливи — повикување на број (број на фактура) → плаќач по ЕДБ / сметка / назив → отворени фактури по износ;
 *            приливи од картички (продажни места / е-трговија) се означуваат за порамнување;
 *  одливи  — фолио број / износ на е-ПДД пресметка → добавувач → отворени влезни фактури по износ;
 *            провизии на банката и даноци се означуваат по категорија.
 * Сигурните совпаѓања се распределуваат веднаш; другите остануваат „за потврда“ со предлог.
 */
class TransactionMatcher
{
    private const TOL = 0.5;

    public function __construct(private PaymentService $payments)
    {
    }

    public function match(BankTransaction $tx): string
    {
        if (in_array($tx->match_status, ['matched', 'ignored'], true)) {
            return $tx->match_status;
        }

        $result = $tx->type === 'income' ? $this->matchIncome($tx) : $this->matchExpense($tx);
        $tx->forceFill($result)->save();

        return $result['match_status'];
    }

    private function matchIncome(BankTransaction $tx): array
    {
        $text = $this->text($tx);
        $amount = (float) $tx->amount;

        // 1. Повикување на број / цел = број на отворена фактура.
        // Само фактури во валутата на изводот: 2.500 EUR на девизна сметка не е 2.500 MKD.
        $currency = $tx->currency ?: 'MKD';
        $open = Invoice::where('user_id', $tx->user_id)->whereNotIn('status', ['cancelled', 'draft'])
            ->whereRaw("COALESCE(currency, 'MKD') = ?", [$currency])
            ->whereRaw('total - paid_amount > ?', [self::TOL])->get();
        foreach ($open as $inv) {
            if ($this->mentionsInvoice($text, $inv)) {
                return $this->allocateTo($tx, collect([$inv]), $inv->client_id);
            }
        }

        // 2. Плаќачот по ЕДБ, сметка или назив → неговите отворени фактури
        $client = $this->findPartner($tx);
        if ($client) {
            $docs = $open->where('client_id', $client->id)->sortBy('issue_date')->values();
            $exact = $docs->first(fn ($i) => abs(($i->total - $i->paid_amount) - $amount) <= self::TOL);
            if ($exact) {
                return $this->allocateTo($tx, collect([$exact]), $client->id);
            }
            if ($docs->isNotEmpty() && abs($docs->sum(fn ($i) => $i->total - $i->paid_amount) - $amount) <= self::TOL) {
                return $this->allocateTo($tx, $docs, $client->id);
            }

            return $this->suggest($tx, $client->id, $docs->take(10)->map(fn ($i) => ['type' => 'invoice', 'id' => $i->id, 'number' => $i->invoice_number, 'open' => round($i->total - $i->paid_amount, 2)]));
        }

        // 3. Приливи од картички (продажно место / е-трговија) — се порамнуваат со дневниот промет
        if (preg_match('/\bPOS\b|\bПОС\b|e-?commerce|е-?трговиј|мерчант|merchant|acquir|порамнување/iu', $text)) {
            return ['match_status' => 'matched', 'category' => 'card_settlement', 'match_suggestion' => null];
        }
        if ($category = $this->ownMovement($text)) {
            return ['match_status' => 'matched', 'category' => $category, 'match_suggestion' => null];
        }

        // 4. Само износ: единствена отворена фактура со точно тој износ
        $byAmount = $open->filter(fn ($i) => abs(($i->total - $i->paid_amount) - $amount) <= self::TOL);
        if ($byAmount->count() === 1) {
            $i = $byAmount->first();
            return $this->suggest($tx, $i->client_id, collect([['type' => 'invoice', 'id' => $i->id, 'number' => $i->invoice_number, 'open' => round($i->total - $i->paid_amount, 2)]]));
        }

        return ['match_status' => 'unmatched', 'match_suggestion' => null];
    }

    private function matchExpense(BankTransaction $tx): array
    {
        $text = $this->text($tx);
        $amount = (float) $tx->amount;

        // 1. е-ПДД: фолио број во повикувањето, или износот на прифатена пресметка
        $calcs = PddCalculation::where('user_id', $tx->user_id)->whereIn('status', ['accepted', 'submitted'])->get();
        $calc = $calcs->first(fn ($c) => $c->folio_number && str_contains(preg_replace('/\D/', '', $text), $c->folio_number))
            ?? ($calcs->filter(fn ($c) => abs((float) ($c->ujp_gross ?? $c->gross) - $amount) <= self::TOL)->count() === 1
                ? $calcs->first(fn ($c) => abs((float) ($c->ujp_gross ?? $c->gross) - $amount) <= self::TOL) : null);
        if ($calc) {
            $this->payments->allocate($tx->user_id, $calc, min($amount, $this->payments->openAmount($calc)), $tx->date, $tx);
            return ['match_status' => 'matched', 'category' => 'payroll', 'match_suggestion' => null];
        }

        // 2. Добавувач → отворени влезни фактури
        $open = IncomingInvoice::where('user_id', $tx->user_id)->whereRaw("COALESCE(currency, 'MKD') = ?", [$tx->currency ?: 'MKD'])
            ->whereRaw('amount - paid_amount > ?', [self::TOL])->get();
        foreach ($open as $inv) {
            if ($inv->invoice_number && $this->mentions($text, $inv->invoice_number)) {
                return $this->allocateTo($tx, collect([$inv]), $inv->client_id);
            }
        }
        // 2б. Плаќање со платежна картичка кај продавач (НЛБ: „MBDP:5740:ПРОДАВАЧ …“, POS): трошок.
        // Примачот на налогот е банката, а не продавачот — затоа пред барањето партнер по сметка.
        if ($this->isCardPurchase($text)) {
            // Внесена влезна фактура со ист износ во ±7 дена = истото плаќање
            $byAmount = $open->filter(fn ($i) => abs(($i->amount - $i->paid_amount) - $amount) <= self::TOL
                && $i->date && abs($i->date->diffInDays($tx->date)) <= 7);
            if ($byAmount->count() === 1) {
                $i = $byAmount->first();

                return $this->suggest($tx, $i->client_id, collect([['type' => 'incoming_invoice', 'id' => $i->id, 'number' => $i->invoice_number, 'open' => round($i->amount - $i->paid_amount, 2)]]))
                    + ['category' => 'card_purchase'];
            }

            return ['match_status' => 'matched', 'category' => 'card_purchase', 'match_suggestion' => null];
        }

        $supplier = $this->findPartner($tx);
        if ($supplier) {
            $docs = $open->where('client_id', $supplier->id)->sortBy('date')->values();
            $exact = $docs->first(fn ($i) => abs(($i->amount - $i->paid_amount) - $amount) <= self::TOL);
            if ($exact) {
                return $this->allocateTo($tx, collect([$exact]), $supplier->id);
            }
            return $this->suggest($tx, $supplier->id, $docs->take(10)->map(fn ($i) => ['type' => 'incoming_invoice', 'id' => $i->id, 'number' => $i->invoice_number, 'open' => round($i->amount - $i->paid_amount, 2)]));
        }

        if ($category = $this->ownMovement($text)) {
            return ['match_status' => 'matched', 'category' => $category, 'match_suggestion' => null];
        }

        // 3. Провизии и даноци
        if (preg_match('/провизиј|надомест(ок)? за|provizij|bank fee|fee\b|одржување на сметка/iu', $text)) {
            return ['match_status' => 'matched', 'category' => 'bank_fee', 'match_suggestion' => null];
        }
        if (preg_match('/УЈП|данок|ДДВ|аконтациј|придонес|ujp|treasury|трезор/iu', $text)) {
            return ['match_status' => 'suggested', 'category' => 'tax', 'match_suggestion' => null];
        }

        return ['match_status' => 'unmatched', 'match_suggestion' => null];
    }

    /** Allocate the transaction to documents oldest first, up to the transaction amount */
    private function allocateTo(BankTransaction $tx, Collection $docs, ?int $partnerId): array
    {
        $left = (float) $tx->amount;
        foreach ($docs as $doc) {
            if ($left <= 0.005) {
                break;
            }
            $part = min($left, $this->payments->openAmount($doc));
            if ($part > 0.005) {
                $this->payments->allocate($tx->user_id, $doc, $part, $tx->date, $tx);
                $left -= $part;
            }
        }
        if ($tx->type === 'income' && $docs->first() instanceof Invoice && !$tx->invoice_id) {
            $tx->invoice_id = $docs->first()->id;
        }

        return [
            'match_status' => 'matched',
            'client_id' => $partnerId ?? $tx->client_id,
            // Over-payment: the rest is an advance / to be refunded
            'match_suggestion' => $left > self::TOL ? ['unallocated' => round($left, 2)] : null,
        ];
    }

    private function suggest(BankTransaction $tx, ?int $partnerId, Collection $docs): array
    {
        return [
            'match_status' => 'suggested',
            'client_id' => $partnerId ?? $tx->client_id,
            'match_suggestion' => ['documents' => $docs->values()->all()],
        ];
    }

    /** Пренос меѓу сопствени сметки (девизи, картичка) или позајмица — не е приход / трошок */
    private function ownMovement(string $text): ?string
    {
        if (preg_match('/купопродажба на девизи|откуп на девизи|конверзиј|префрлање|пренос (на )?средства|банкарска карти|сопствена сметка/iu', $text)) {
            return 'transfer';
        }
        if (preg_match('/позајмиц|заем\b|кредит\b/iu', $text)) {
            return 'loan';
        }

        return null;
    }

    private function findPartner(BankTransaction $tx): ?Client
    {
        $clients = Client::where('user_id', $tx->user_id)->get(['id', 'name', 'company', 'tax_number', 'bank_account']);
        $digits = fn ($s) => preg_replace('/\D/', '', (string) $s);

        if ($tax = $digits($tx->counterparty_tax_number)) {
            if ($c = $clients->first(fn ($c) => $c->tax_number && str_ends_with($digits($c->tax_number), $tax))) {
                return $c;
            }
        }
        if (($acc = $digits($tx->counterparty_account)) && strlen($acc) >= 8) {
            if ($c = $clients->first(fn ($c) => $c->bank_account && $digits($c->bank_account) === $acc)) {
                return $c;
            }
        }
        if ($name = $this->norm($tx->counterparty_name)) {
            return $clients->first(fn ($c) => ($c->company && $this->norm($c->company) === $name) || $this->norm($c->name) === $name);
        }

        return null;
    }

    private function text(BankTransaction $tx): string
    {
        return trim(implode(' ', array_filter([$tx->payment_reference, $tx->reference, $tx->description])));
    }

    /** Does the text mention this document number (as a whole token, ignoring spaces / prefixes)? */
    /**
     * Дали уплатата ја спомнува фактурата: целиот број („Ф 50-2026“) или секвенцата и годината во
     * кој било редослед и со кој било разделувач — банките пишуваат „ф-ра бр. 2026/50“, „50/2026“, „50-26“.
     */
    private function mentionsInvoice(string $text, Invoice $inv): bool
    {
        if ($this->mentions($text, $inv->invoice_number)) {
            return true;
        }
        $seq = (int) $inv->invoice_sequence;
        $year = (int) $inv->invoice_year;
        if ($seq < 1 || $year < 2000) {
            return false;
        }
        $t = mb_strtolower($text);
        $y = '(?:' . $year . '|' . substr((string) $year, 2) . ')';
        $s = '0*' . $seq;
        $sep = '\\s*[\\-\\/\\.\\s]\\s*';

        return (bool) preg_match('/(?<!\\d)(?:' . $s . $sep . $y . '|' . $y . $sep . $s . ')(?!\\d)/u', $t);
    }

    /** Плаќање со картичка кај продавач (не провизија и не подигање готовина) */
    private function isCardPurchase(string $text): bool
    {
        if (preg_match('/подигањ|ATM|банкомат|cash withdrawal/iu', $text)) {
            return false;
        }

        return (bool) preg_match('/(^|\s)MBDP:|\bPOS\b|\bПОС\b|картичк[аи] кај|card purchase|купување со картичка/iu', $text);
    }

    private function mentions(string $text, ?string $number): bool
    {
        if (!$number || strlen(preg_replace('/\D/', '', $number)) < 2) {
            return false;
        }
        // Separators may be written as -, / or a space; strtr replaces in one pass
        $n = strtr(preg_quote(mb_strtolower(trim($number)), '/'), ['\-' => '[\-\/ ]?', '\/' => '[\-\/ ]?']);

        return (bool) preg_match('/(?<![\d])' . $n . '(?![\d])/u', mb_strtolower($text));
    }

    private function norm(?string $s): string
    {
        $s = mb_strtolower((string) $s);
        $s = preg_replace('/\b(дооел|доо|ад|ттд|дпту|dooel|doo|ad)\b|[.,"„“\'-]/u', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }
}
