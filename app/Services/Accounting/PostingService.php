<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\BankTransaction;
use App\Models\Expense;
use App\Models\GoodsReceipt;
use App\Models\IncomingInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PaymentAllocation;
use App\Models\PddCalculation;
use App\Models\User;
use App\Services\CurrencyConverter;
use App\Services\StockValuationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Автоматско книжење: од документите во програмата се прават налози за книжење (двојно
 * книговодство) по сметковниот план од Правилникот (Сл. весник 174/2011).
 *
 *  Фактура           Д 120 купувач          / П 741 приход, П 230 ДДВ (одобрение / сторно: црвено сторно)
 *  Авансна фактура   Д 120 купувач          / П 222 примени аванси, П 230 ДДВ; конечната ја затвора 222
 *  Е-трговија (ден)  Д 127 картички          / П 741 приход, П 740 достава, П 230 ДДВ
 *  Z-извештај        Д 102 благајна, Д 127   / П 741 приход, П 230 ДДВ
 *  Пренесена обврска Д 130 / П 230 истовремено (влезна од странство или по чл. 32-а)
 *  Картички (прилив) Д 100 банка, Д 446 провизија / П 127 (бруто = нето + провизија)
 *  Патен налог       Д 440 дневници и патни  / П 143 аконтација, П 241 обврска кон патникот
 *  Излез на стока    Д 701 набавна вредност  / П 660 стоки (по просечна набавна цена, како во извештаите)
 *  Приемница         Д 660 стоки             / П 220 добавувач
 *  Влезна фактура    Д 4xx трошок, Д 130 ДДВ / П 220 добавувач (поврзана со приемница: само ДДВ)
 *  Извод             Д 100 банка / П 120 купувач;  Д 220 добавувач / П 100 банка; провизии 446 …
 *  е-ПДД             Д 419 бруто / П 252 нето, П 235 ПДД;  плаќање Д 252, 235 / П 100
 *  Вишок / кусок / промоција: 764 / 464 / 417
 *
 * Налозите се прават повторно од документите (rebuild) за сè по заклучениот период,
 * па секоја промена на документ веднаш се гледа во книгите. Рачните налози не се допираат.
 */
class PostingService
{
    private array $map;
    private ?object $agency;
    private CurrencyConverter $fx;
    private array $warnings = [];

    public function __construct(private StockValuationService $valuation)
    {
        $this->fx = new CurrencyConverter();
    }

    /**
     * Fingerprint of everything that is posted: number of rows and the latest change per table
     * (counts catch deleted documents, timestamps catch edits).
     */
    public function signature(User $user): string
    {
        $parts = [];
        foreach ([
            'invoices' => 'updated_at', 'invoice_items' => null, 'shopify_orders' => 'updated_at', 'goods_receipts' => 'updated_at',
            'goods_issues' => 'updated_at', 'stock_movements' => 'created_at', 'incoming_invoices' => 'updated_at', 'expenses' => 'updated_at',
            'bank_transactions' => 'updated_at', 'payment_allocations' => 'updated_at', 'pdd_calculations' => 'updated_at',
            'cash_entries' => 'updated_at', 'vat_returns' => 'updated_at', 'payroll_runs' => 'updated_at', 'fixed_assets' => 'updated_at',
            'daily_fiscal_reports' => 'updated_at', 'travel_orders' => 'updated_at', 'invoice_advances' => null, 'employees' => 'updated_at', 'expense_categories' => 'updated_at',
        ] as $table => $stamp) {
            $q = match ($table) {
                'invoice_items', 'invoice_advances' => DB::table($table)->join('invoices', 'invoices.id', '=', "{$table}.invoice_id")->where('invoices.user_id', $user->id),
                default => DB::table($table)->where('user_id', $user->id),
            };
            $row = $q->selectRaw('COUNT(*) as c' . ($stamp ? ", MAX({$stamp}) as m" : ", MAX({$table}.updated_at) as m"))->first();
            $parts[] = $table . ':' . $row->c . ':' . $row->m;
        }
        $agency = $user->agency;
        $parts[] = json_encode([$agency?->books_from, $agency?->locked_until, $agency?->account_mapping, $agency?->vat_status, $agency?->vat_registered_from,
            $agency?->card_commission_rate, $agency?->legal_form]);

        return md5(implode('|', $parts));
    }

    /** Are there documents changed after the last posting? */
    public function isStale(User $user): bool
    {
        return !$user->agency?->posted_at || \Illuminate\Support\Facades\Cache::get("posting-signature-{$user->id}") !== $this->signature($user);
    }

    public function rebuildIfStale(User $user): void
    {
        if ($user->agency && $this->isStale($user)) {
            $this->rebuild($user);
        }
    }

    /** @return array{entries: int, warnings: array} */
    public function rebuild(User $user): array
    {
        Account::ensureChart($user->id);
        $this->agency = $user->agency;
        $this->map = array_merge(config('accounting.accounts'), $this->agency?->account_mapping ?? []);
        $this->warnings = [];

        $locked = $this->agency?->locked_until?->toDateString();
        $from = $this->agency?->books_from?->toDateString();

        $entries = array_merge(
            $this->invoices($user),
            $this->shopifyDays($user),
            $this->stock($user),
            $this->incomingInvoices($user),
            $this->cashExpenses($user),
            $this->payroll($user),
            $this->depreciation($user),
            $this->bank($user),
            $this->cash($user),
            $this->manualPayments($user),
            $this->fiscalReports($user),
            $this->travelOrders($user),
        );

        DB::transaction(function () use ($user, $entries, $locked, $from) {
            JournalEntry::where('user_id', $user->id)->where('kind', 'auto')
                ->when($locked, fn ($q) => $q->where('date', '>', $locked))->delete();

            foreach ($entries as $e) {
                if (($locked && $e['date'] <= $locked) || ($from && $e['date'] < $from)) {
                    continue;
                }
                $lines = $this->balance($e);
                if (!$lines) {
                    continue;
                }
                $entry = JournalEntry::create([
                    'user_id' => $user->id, 'date' => $e['date'], 'kind' => 'auto', 'doc_type' => $e['doc_type'],
                    'source_key' => $e['key'], 'description' => mb_substr($e['description'], 0, 250),
                ]);
                JournalLine::insert(array_map(fn ($l) => [
                    'journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $e['date'], 'account_code' => $l[0],
                    'debit' => round($l[1], 2), 'credit' => round($l[2], 2), 'partner_id' => $l[3] ?? null, 'description' => isset($l[4]) ? mb_substr($l[4], 0, 250) : null,
                    'cost_center_id' => $l[5] ?? null,
                ], $lines));
            }

            $this->renumber($user->id);
            $user->agency?->forceFill(['posted_at' => now()])->saveQuietly();
        });
        \Illuminate\Support\Facades\Cache::forever("posting-signature-{$user->id}", $this->signature($user->fresh()));

        return ['entries' => count($entries), 'warnings' => $this->warnings];
    }

    /** Налозите добиваат реден број по година, по датум */
    public function renumber(int $userId): void
    {
        $n = [];
        foreach (JournalEntry::where('user_id', $userId)->orderBy('date')->orderByRaw("FIELD(kind, 'opening', 'auto', 'manual', 'closing')")->orderBy('id')->get(['id', 'date']) as $e) {
            $year = $e->date->year;
            $n[$year] = ($n[$year] ?? 0) + 1;
            JournalEntry::whereKey($e->id)->update(['number' => $n[$year]]);
        }
    }

    // ---------------------------------------------------------------- sources

    private function invoices(User $user): array
    {
        $out = [];
        foreach ($user->invoices()->with(['client:id,name,company,is_foreign', 'advances.advanceInvoice:id,issue_date,invoice_number'])->whereNotIn('status', ['cancelled', 'draft'])
            ->get(['id', 'client_id', 'invoice_number', 'issue_date', 'currency', 'total', 'tax_amount', 'document_type', 'cost_center_id']) as $inv) {
            $date = $inv->issue_date->toDateString();
            $payer = VatService::isPayerOn($this->agency, $date);
            $total = $this->mkd((float) $inv->total, $inv->currency, $date);
            $tax = $payer ? $this->mkd((float) $inv->tax_amount, $inv->currency, $date) : 0;
            $foreign = (bool) $inv->client?->is_foreign;
            $customers = $this->acc($foreign ? 'customers_foreign' : 'customers');
            $label = $inv->documentLabel() . ' ' . $inv->invoice_number . ' — ' . ($inv->client?->company ?: $inv->client?->name);
            $cc = $inv->cost_center_id;

            if ($inv->document_type === 'advance') {
                // Примен аванс: обврска кон купувачот до конечната фактура, ДДВ веднаш
                $out[] = $this->entry($date, 'invoice', "invoice:{$inv->id}", $label, [
                    [$customers, $total, 0, $inv->client_id],
                    [$this->acc($foreign ? 'advances_received_foreign' : 'advances_received'), 0, $total - $tax, $inv->client_id],
                    [$this->acc('output_vat'), 0, $tax],
                ]);
                continue;
            }

            // Конечна фактура: одбиените аванси го затвораат 222 (по курсот на авансот), а ДДВ се намалува
            // за веќе пресметаниот ДДВ на авансот
            $advAmount = $advBaseAt = $advBaseNow = $advTaxAt = 0.0;
            foreach ($inv->advances as $a) {
                $advDate = $a->advanceInvoice?->issue_date?->toDateString() ?? $date;
                $advAmount += $this->mkd($a->amount, $inv->currency, $date);
                $advBaseNow += $this->mkd($a->base, $inv->currency, $date);
                $advBaseAt += $this->mkd($a->base, $inv->currency, $advDate);
                $advTaxAt += $payer ? $this->mkd($a->tax, $inv->currency, $advDate) : 0;
            }
            $lines = [
                [$customers, $total - $advAmount, 0, $inv->client_id],
                [$this->acc($foreign ? 'advances_received_foreign' : 'advances_received'), $advBaseAt, 0, $inv->client_id, 'Одбиен аванс'],
                [$this->acc($foreign ? 'sales_foreign' : 'sales_goods'), 0, $total - $tax - $advBaseNow + $advBaseAt, null, null, $cc],
                [$this->acc('output_vat'), 0, $tax - $advTaxAt],
            ];
            $diff = round(($total - $advAmount + $advBaseAt) - ($total - $tax - $advBaseNow + $advBaseAt + $tax - $advTaxAt), 2);
            $this->fxLine($lines, $diff);
            $out[] = $this->entry($date, 'invoice', "invoice:{$inv->id}", $label, $lines);
        }

        return $out;
    }

    /** Е-трговија: еден налог по ден (македонски календарски ден на нарачката) */
    private function shopifyDays(User $user): array
    {
        $days = [];
        foreach ($user->shopifyOrders()->get(['id', 'ordered_at', 'total_price', 'subtotal_price', 'total_tax', 'currency']) as $o) {
            $day = StockValuationService::localDate($o->getRawOriginal('ordered_at'));
            $total = $this->mkd((float) $o->total_price, $o->currency ?: 'MKD', $day);
            $sub = $this->mkd((float) $o->subtotal_price, $o->currency ?: 'MKD', $day);
            $tax = VatService::isPayerOn($this->agency, $day) ? $this->mkd((float) $o->total_tax, $o->currency ?: 'MKD', $day) : 0;
            $d = &$days[$day];
            $d['total'] = ($d['total'] ?? 0) + $total;
            $d['goods'] = ($d['goods'] ?? 0) + $sub - $tax;
            $d['shipping'] = ($d['shipping'] ?? 0) + max(0, $total - $sub);
            $d['tax'] = ($d['tax'] ?? 0) + $tax;
            $d['count'] = ($d['count'] ?? 0) + 1;
            unset($d);
        }

        $out = [];
        foreach ($days as $day => $d) {
            $out[] = $this->entry($day, 'shopify_day', "shopify-day:{$day}", 'Е-трговија ' . Carbon::parse($day)->format('d.m.Y') . " ({$d['count']} нарачки)", [
                [$this->acc('card_receivables'), $d['total'], 0],
                [$this->acc('sales_goods'), 0, $d['goods']],
                [$this->acc('sales_services'), 0, $d['shipping']],
                [$this->acc('output_vat'), 0, $d['tax']],
            ]);
        }

        return $out;
    }

    /**
     * Магацин по набавна вредност — истите износи како во сметководствените извештаи
     * (StockValuationService): влез на стока и набавна вредност на секој излез.
     */
    private function stock(User $user): array
    {
        $docs = $this->valuation->documents($user->id);
        $perDoc = [];
        foreach ($this->valuation->events($user->id) as $e) {
            $k = $e['doc_key'];
            $perDoc[$k] ??= ['type' => $e['doc_type'], 'date' => $e['date'], 'cost' => 0.0, 'vat' => 0.0];
            $perDoc[$k]['cost'] += $e['cost_value'];
            if ($e['doc_type'] === 'issue') {
                $perDoc[$k]['vat'] += (float) $e['sales_tax'];
            }
        }

        $suppliers = GoodsReceipt::where('user_id', $user->id)->pluck('supplier_id', 'id');
        $out = [];
        $shopifyCogs = [];
        foreach ($perDoc as $key => $d) {
            $cost = round($d['cost'], 2);
            if (abs($cost) < 0.005) {
                continue;
            }
            $meta = $docs[$key] ?? [];
            $label = trim(($meta['number'] ?? '') . (empty($meta['partner']) ? '' : ' — ' . $meta['partner']));
            $payer = VatService::isPayerOn($this->agency, $d['date']);

            switch ($d['type']) {
                case 'receipt':
                    $out[] = $this->entry($d['date'], 'receipt', "stock:{$key}", 'Приемница ' . $label, [
                        [$this->acc('goods'), $cost, 0],
                        [$this->acc('suppliers'), 0, $cost, $suppliers[$meta['id'] ?? 0] ?? null],
                    ]);
                    break;
                case 'opening':
                    $out[] = $this->entry($d['date'], 'opening_stock', "stock:{$key}", 'Почетна залиха ' . $label, [
                        [$this->acc('goods'), $cost, 0],
                        [$this->acc('opening_equity'), 0, $cost],
                    ]);
                    break;
                case 'return':
                    $out[] = $this->entry($d['date'], 'return', "stock:{$key}", 'Поврат од купувач ' . $label, [
                        [$this->acc('goods'), $cost, 0],
                        [$this->acc('cogs'), 0, $cost],
                    ]);
                    break;
                case 'surplus':
                    $out[] = $this->entry($d['date'], 'surplus', "stock:{$key}", 'Вишок ' . $label, [
                        [$this->acc('goods'), $cost, 0],
                        [$this->acc('surplus'), 0, $cost],
                    ]);
                    break;
                case 'shortage':
                case 'writeoff':
                    $out[] = $this->entry($d['date'], $d['type'], "stock:{$key}", ($d['type'] === 'writeoff' ? 'Кало, крш, растур ' : 'Кусок ') . $label, [
                        [$this->acc('shortage'), $cost, 0],
                        [$this->acc('goods'), 0, $cost],
                    ]);
                    break;
                case 'issue':
                    // Промоција / гратис: набавна вредност + ДДВ на бесплатниот промет
                    $vat = $payer ? round($d['vat'], 2) : 0;
                    $out[] = $this->entry($d['date'], 'issue', "stock:{$key}", 'Испратница (промоција) ' . $label, [
                        [$this->acc('promotion'), $cost + $vat, 0],
                        [$this->acc('goods'), 0, $cost],
                        [$this->acc('output_vat'), 0, $vat],
                    ]);
                    break;
                case 'invoice':
                    $out[] = $this->entry($d['date'], 'cogs', "stock:{$key}", 'Набавна вредност — фактура ' . $label, [
                        [$this->acc('cogs'), $cost, 0],
                        [$this->acc('goods'), 0, $cost],
                    ]);
                    break;
                case 'shopify':
                    $shopifyCogs[$d['date']] = ($shopifyCogs[$d['date']] ?? 0) + $cost;
                    break;
            }
        }
        foreach ($shopifyCogs as $day => $cost) {
            $out[] = $this->entry($day, 'cogs', "cogs-shopify:{$day}", 'Набавна вредност — е-трговија ' . Carbon::parse($day)->format('d.m.Y'), [
                [$this->acc('cogs'), $cost, 0],
                [$this->acc('goods'), 0, $cost],
            ]);
        }

        return $out;
    }

    private function incomingInvoices(User $user): array
    {
        $withReceipt = GoodsReceipt::where('user_id', $user->id)->whereNotNull('incoming_invoice_id')->pluck('incoming_invoice_id')->flip();
        $out = [];
        foreach (IncomingInvoice::where('user_id', $user->id)->with(['items', 'client:id,is_foreign', 'expenseCategory'])->get() as $inv) {
            $date = $inv->date->toDateString();
            $payer = VatService::isPayerOn($this->agency, $date);
            $total = $this->mkd((float) $inv->amount, $inv->currency ?: 'MKD', $date);
            $vat = $payer ? $this->mkd((float) $inv->items->sum('tax_amount'), $inv->currency ?: 'MKD', $date) : 0;
            $supplier = $inv->client?->is_foreign ? 'suppliers_foreign' : 'suppliers';
            $label = ($inv->document_type === 'credit_note' ? 'Книжно одобрение од добавувач ' : 'Влезна фактура ') . ($inv->invoice_number ?: '') . ' — ' . $inv->supplier_name;
            $cc = $inv->cost_center_id;

            // ДДВ го пресметува примателот (услуги од странство, чл. 32-а): обврска и претходен данок истовремено
            $selfVat = [];
            if ($payer && ($inv->client?->is_foreign || $inv->isReverseCharge())) {
                $x = round($total * (float) ($inv->reverse_charge_rate ?: 18) / 100, 2);
                $selfVat = [[$this->acc('input_vat'), $x, 0, null, 'ДДВ пресметан од примателот'], [$this->acc('output_vat'), 0, $x, null, 'ДДВ пресметан од примателот']];
            }

            if ($inv->kind === 'goods' || $withReceipt->has($inv->id)) {
                // The goods came in through the приемница (Д 660 / П 220); the invoice adds its ДДВ
                $out[] = $this->entry($date, 'incoming_invoice', "incoming:{$inv->id}", $label . ' (ДДВ, стоката е во приемница)', array_merge([
                    [$this->acc('input_vat'), $vat, 0],
                    [$this->acc($supplier), 0, $vat, $inv->client_id],
                ], $selfVat));
                continue;
            }
            $out[] = $this->entry($date, 'incoming_invoice', "incoming:{$inv->id}", $label, array_merge([
                // Трошокот на контото од категоријата (закупнина 414, телефон 411…), инаку 449
                [$inv->kind === 'asset' ? $this->acc('fixed_assets') : ($inv->expenseCategory?->accountCode() ?? $this->acc('other_expense')), $total - $vat, 0, null, null, $inv->kind === 'asset' ? null : $cc],
                [$this->acc('input_vat'), $vat, 0],
                [$this->acc($supplier), 0, $total, $inv->client_id],
            ], $selfVat));
        }

        return $out;
    }

    /** Трошоци без влезна фактура и без извод: платени во готово */
    private function cashExpenses(User $user): array
    {
        $out = [];
        foreach (Expense::where('user_id', $user->id)->whereNull('incoming_invoice_id')->whereNull('bank_transaction_id')->with('category')->get(['id', 'name', 'amount', 'date', 'cost_center_id', 'category_id']) as $x) {
            $date = Carbon::parse($x->date)->toDateString();
            $out[] = $this->entry($date, 'expense', "expense:{$x->id}", 'Трошок ' . $x->name, [
                [$x->category?->accountCode() ?? $this->acc('other_expense'), (float) $x->amount, 0, null, null, $x->cost_center_id],
                [$this->acc('cash'), 0, (float) $x->amount],
            ]);
        }

        return $out;
    }

    /** е-ПДД: пресметка на договорите на дело (бруто трошок, нето обврска кон лицата, ПДД) */
    private function payroll(User $user): array
    {
        $out = [];
        // Плати: бруто трошок / нето обврска кон вработените, придонеси и ПДД
        foreach (\App\Models\PayrollRun::where('user_id', $user->id)->with('items.employee:id,cost_center_id')->get() as $r) {
            $date = Carbon::createFromFormat('Y-m', $r->period)->endOfMonth()->toDateString();
            // Бруто трошокот по место на трошок на вработениот
            $byCenter = [];
            foreach ($r->items as $item) {
                $cc = $item->employee?->cost_center_id ?? 0;
                $byCenter[$cc] = ($byCenter[$cc] ?? 0) + (float) $item->gross;
            }
            $assigned = array_sum($byCenter);
            $expense = [];
            foreach ($byCenter as $cc => $gross) {
                $expense[] = [$this->acc('salaries_expense'), $gross, 0, null, null, $cc ?: null];
            }
            if (abs((float) $r->gross - $assigned) > 0.005) {
                $expense[] = [$this->acc('salaries_expense'), (float) $r->gross - $assigned, 0];
            }
            $out[] = $this->entry($date, 'payroll', "payroll:{$r->id}", 'Плата за ' . Carbon::createFromFormat('Y-m', $r->period)->format('m.Y'), array_merge($expense, [
                [$this->acc('salaries_payable'), 0, $r->net],
                [$this->acc('contributions_payable'), 0, $r->contributions],
                [$this->acc('pit_payable'), 0, $r->pit],
            ]));
        }
        foreach (PddCalculation::where('user_id', $user->id)->whereIn('status', ['submitted', 'accepted', 'paid'])->with('contracts')->get() as $c) {
            $date = $c->payment_date->toDateString();
            $lines = [[$this->acc('services_expense'), (float) $c->gross, 0]];
            foreach ($c->contracts as $k) {
                $lines[] = [$this->acc('individuals'), 0, (float) $k->net, $k->client_id, 'Договор ' . $k->number];
            }
            $lines[] = [$this->acc('pit_payable'), 0, (float) $c->tax];
            $out[] = $this->entry($date, 'pdd', "pdd:{$c->id}", 'е-ПДД ' . $c->number . ' — договори на дело', $lines);
        }

        return $out;
    }

    /** Изводи: секоја ставка по нејзината распределба или категорија */
    private function bank(User $user): array
    {
        $out = [];
        $txs = BankTransaction::where('user_id', $user->id)->with(['bankAccount:id,currency', 'allocations.document'])->get();
        $expenseByTx = Expense::where('user_id', $user->id)->whereNotNull('bank_transaction_id')->with('category')->get()->keyBy('bank_transaction_id');
        foreach ($txs as $tx) {
            if ($tx->match_status === 'ignored') {
                continue;
            }
            $date = $tx->date->toDateString();
            $cur = $tx->currency ?: 'MKD';
            $amount = $this->mkd((float) $tx->amount, $cur, $date);
            $bank = $this->acc(($tx->bankAccount?->currency ?? $cur) === 'MKD' ? 'bank' : 'bank_foreign');
            $who = $tx->counterparty_name ?: $tx->description ?: '';
            $lines = [];
            $left = $amount;

            foreach ($tx->allocations as $a) {
                $part = $this->mkd((float) $a->amount, $cur, $date);
                $left -= $part;
                $doc = $a->document;
                if ($a->document_type === 'invoice') {
                    // Побарувањето се затвора по курсот од денот на фактурата; разликата е курсна разлика
                    $atDoc = $doc && $doc->currency !== 'MKD' ? $this->mkd((float) $a->amount, $doc->currency, $doc->issue_date->toDateString()) : $part;
                    $lines[] = [$this->acc($doc?->client?->is_foreign ? 'customers_foreign' : 'customers'), 0, $atDoc, $doc?->client_id, 'Фактура ' . $doc?->invoice_number];
                    $this->fxLine($lines, $part - $atDoc);
                } elseif ($a->document_type === 'incoming_invoice') {
                    $atDoc = $doc && ($doc->currency ?: 'MKD') !== 'MKD' ? $this->mkd((float) $a->amount, $doc->currency, $doc->date->toDateString()) : $part;
                    $lines[] = [$this->acc($doc?->client?->is_foreign ? 'suppliers_foreign' : 'suppliers'), $atDoc, 0, $doc?->client_id, 'Влезна фактура ' . $doc?->invoice_number];
                    $this->fxLine($lines, $atDoc - $part);
                } elseif ($a->document_type === 'pdd_calculation' && $doc) {
                    // Посебни налози од изводот: уплата до Трезор = данок; уплата до лице = неговото нето.
                    // Збирен налог (една ставка за сè) или непознат примач: пропорционално по договорите.
                    $label = 'е-ПДД ' . $doc->number;
                    if ($this->isTreasuryPayment($tx)) {
                        $lines[] = [$this->acc('pit_payable'), $part, 0, null, $label];
                    } elseif ($person = $this->contractForPayee($doc->contracts, $tx)) {
                        $lines[] = [$this->acc('individuals'), $part, 0, $person->client_id, $label];
                    } else {
                        $gross = max(0.01, (float) ($doc->ujp_gross ?? $doc->gross));
                        $taxPart = round($part * (float) $doc->tax / $gross, 2);
                        foreach ($doc->contracts as $k) {
                            $lines[] = [$this->acc('individuals'), round($part * (float) $k->net / $gross, 2), 0, $k->client_id, $label];
                        }
                        $lines[] = [$this->acc('pit_payable'), $taxPart, 0, null, $label];
                    }
                }
            }

            if (abs($left) > 0.005) {
                $soleTrader = (bool) $this->agency?->isSoleTrader();
                $counter = match (true) {
                    $tx->type === 'income' && $tx->category === 'card_settlement' => 'card_receivables',
                    $tx->category === 'transfer' => 'transfer',
                    // Трговец поединец: приватни повлекувања / вложувања на сопственикот
                    $soleTrader && $tx->category === 'owner' => 'owner_account',
                    $tx->category === 'travel' => 'travel_payable',
                    $tx->type === 'income' && in_array($tx->category, ['loan', 'owner'], true) => 'loans_received',
                    in_array($tx->category, ['loan', 'owner'], true) => 'loans_given',
                    $tx->type === 'income' => 'suspense_in',
                    $tx->category === 'bank_fee' => 'bank_fees',
                    $tx->category === 'tax' => 'other_taxes',
                    // Поврат на ДДВ од Трезор го затвора побарувањето за претходен данок; уплата — обврската
                    $tx->category === 'vat' => $tx->type === 'income' ? 'input_vat' : 'output_vat',
                    $tx->category === 'profit_tax' => $soleTrader ? 'pit_payable' : 'profit_tax_payable',
                    $tx->category === 'payroll_taxes' => 'contributions_payable',
                    $tx->category === 'payroll' => 'individuals',
                    $tx->category === 'salary' => 'salaries_payable',
                    in_array($tx->category, ['expense', 'card_purchase'], true) => 'other_expense',
                    default => 'suspense_out',
                };
                // Прилив од картички: банката плаќа нето, провизијата се одвојува по стапката од поставките
                $rate = (float) ($this->agency?->card_commission_rate ?? 0);
                if ($counter === 'card_receivables' && $rate > 0 && $rate < 100) {
                    $commission = round($left * $rate / (100 - $rate), 2);
                    $lines[] = [$this->acc('card_fees'), $commission, 0, null, 'Провизија за картички ' . rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '%'];
                    $left += $commission;
                }
                // Придонеси + персонален данок од плата во еден налог: се дели по пресметката на платата
                if ($tx->category === 'payroll_taxes' && $tx->type === 'expense') {
                    $run = ($tx->match_suggestion['payroll_run_id'] ?? null) ? \App\Models\PayrollRun::find($tx->match_suggestion['payroll_run_id']) : null;
                    $part = $tx->match_suggestion['part'] ?? null;
                    if ($part === 'pit') {
                        $counter = 'pit_payable';
                    } elseif ($part === 'all' && $run && $run->pit > 0 && $run->pit < $left) {
                        $lines[] = [$this->acc('pit_payable'), round($run->pit, 2), 0, null, $who];
                        $left = round($left - $run->pit, 2);
                    }
                }
                // Трошок платен од сметка, внесен во Трошоци со категорија → контото на категоријата
                $account = $this->acc($counter);
                if ($counter === 'other_expense' && ($cat = $expenseByTx->get($tx->id)?->category)) {
                    $account = $cat->accountCode();
                }
                $lines[] = $tx->type === 'income'
                    ? [$account, 0, $left, $tx->client_id, $who]
                    : [$account, $left, 0, $tx->client_id, $who];
            }

            $lines[] = $tx->type === 'income' ? [$bank, $amount, 0] : [$bank, 0, $amount];
            $out[] = $this->entry($date, 'bank', "bank:{$tx->id}", 'Извод ' . ($tx->batch_number ? $tx->batch_number . '/' . $tx->batch_year : '') . ' — ' . $who, $lines);
        }

        return $out;
    }

    /** Амортизација: месечно по средство, групирано во еден налог по месец (Д 432 / П 019 или 009) */
    private function depreciation(User $user): array
    {
        $byMonth = [];
        $centers = [];
        foreach (\App\Models\FixedAsset::where('user_id', $user->id)->get() as $a) {
            $group = config('fixed_assets.groups')[$a->group_code] ?? [];
            $accumulated = $group['accumulated'] ?? '019';
            foreach ($a->schedule(now()->endOfMonth()->toDateString()) as $month => $amount) {
                $byMonth[$month][$accumulated] = ($byMonth[$month][$accumulated] ?? 0) + $amount;
                $centers[$month][$a->cost_center_id ?? 0] = ($centers[$month][$a->cost_center_id ?? 0] ?? 0) + $amount;
            }
            // Расходување / продажба: сегашната вредност оди на расход (460)
            if ($a->disposed_at) {
                $book = $a->bookValue($a->disposed_at->toDateString());
                $acc = $group['account'] ?? '013';
                $out[] = $this->entry($a->disposed_at->toDateString(), 'asset_disposal', "asset-disposal:{$a->id}", 'Расходување на основно средство ' . $a->name, [
                    [$accumulated, $a->cost - $book, 0],
                    ['460', $book, 0],
                    [$acc, 0, $a->cost],
                ]);
            }
        }
        foreach ($byMonth as $month => $accounts) {
            $date = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
            $lines = [];
            foreach ($centers[$month] ?? [0 => array_sum($accounts)] as $cc => $amount) {
                $lines[] = [$this->acc('depreciation'), $amount, 0, null, null, $cc ?: null];
            }
            foreach ($accounts as $acc => $amount) {
                $lines[] = [(string) $acc, 0, $amount];
            }
            $out[] = $this->entry($date, 'depreciation', "depreciation:{$month}", 'Амортизација за ' . Carbon::createFromFormat('Y-m', $month)->format('m.Y'), $lines);
        }

        return $out ?? [];
    }

    /** Благајна: уплатници и исплатници, по распределба на фактура или по вид */
    private function cash(User $user): array
    {
        $out = [];
        // Уплатницата за готовината од Z-извештајот се книжи со самиот Z-извештај
        foreach (\App\Models\CashEntry::where('user_id', $user->id)->whereNull('daily_fiscal_report_id')->with('allocations.document')->get() as $c) {
            $date = $c->date->toDateString();
            $lines = [];
            $left = (float) $c->amount;
            foreach ($c->allocations as $a) {
                $left -= $a->amount;
                $doc = $a->document;
                $lines[] = $a->document_type === 'invoice'
                    ? [$this->acc('customers'), 0, $a->amount, $doc?->client_id, 'Фактура ' . $doc?->invoice_number]
                    : [$this->acc('suppliers'), $a->amount, 0, $doc?->client_id, 'Влезна фактура ' . $doc?->invoice_number];
            }
            if ($left > 0.005) {
                if ($c->type === 'in' && $c->category === 'sales') {
                    // Готовинска продажба: приход и ДДВ (18%) за обврзник
                    $tax = VatService::isPayerOn($this->agency, $date) ? round($left * 18 / 118, 2) : 0;
                    $lines[] = [$this->acc('sales_goods'), 0, $left - $tax];
                    $lines[] = [$this->acc('output_vat'), 0, $tax];
                } else {
                    $counter = match ($c->category) {
                        'bank_deposit', 'bank_withdrawal' => 'transfer',
                        'expense' => 'other_expense',
                        'advance' => 'travel_advances',
                        'travel' => 'travel_payable',
                        'owner' => $this->agency?->isSoleTrader() ? 'owner_account' : ($c->type === 'in' ? 'loans_received' : 'loans_given'),
                        'salary' => 'individuals',
                        default => $c->type === 'in' ? 'suspense_in' : 'suspense_out',
                    };
                    $lines[] = $c->type === 'in' ? [$this->acc($counter), 0, $left, $c->client_id] : [$this->acc($counter), $left, 0, $c->client_id];
                }
            }
            $lines[] = $c->type === 'in' ? [$this->acc('cash'), (float) $c->amount, 0] : [$this->acc('cash'), 0, (float) $c->amount];
            $out[] = $this->entry($date, 'cash', "cash:{$c->id}", ($c->type === 'in' ? 'Уплатница ' : 'Исплатница ') . $c->number . ' — ' . $c->description, $lines);
        }

        return $out;
    }

    /**
     * Фискален апарат: Z-извештај на касата — готовината во благајна, картичките во 127 (ги затвора
     * приливот од банката), приход и ДДВ по стапки.
     */
    private function fiscalReports(User $user): array
    {
        $out = [];
        foreach ($user->dailyFiscalReports()->where('mode', 'register')->get() as $z) {
            $date = $z->date->toDateString();
            $payer = VatService::isPayerOn($this->agency, $date);
            $rows = $z->byRate();
            $gross = array_sum(array_column($rows, 'gross'));
            $tax = $payer ? array_sum(array_column($rows, 'tax')) : 0;
            $cash = min((float) $z->cash, $gross);
            $out[] = $this->entry($date, 'fiscal', "fiscal:{$z->id}", 'Z-извештај ' . ($z->report_number ?: $z->date->format('d.m.Y')) . ($z->fiscal_device ? " ({$z->fiscal_device})" : ''), [
                [$this->acc('cash'), $cash, 0],
                [$this->acc('card_receivables'), $gross - $cash, 0, null, 'Картички и друго плаќање'],
                [$this->acc('sales_goods'), 0, $gross - $tax, null, null, $z->cost_center_id],
                [$this->acc('output_vat'), 0, $tax],
            ]);
        }

        return $out;
    }

    /** Патни налози: трошокот на денот на пресметката, аконтацијата се затвора, разликата е обврска кон патникот */
    private function travelOrders(User $user): array
    {
        $out = [];
        foreach (\App\Models\TravelOrder::where('user_id', $user->id)->where('status', 'settled')->with('employee:id,name')->get() as $t) {
            $date = ($t->settled_at ?? $t->return_at ?? $t->date)->toDateString();
            $total = $t->total();
            $fromAdvance = min($t->advance, $total);
            $out[] = $this->entry($date, 'travel', "travel:{$t->id}", 'Патен налог ' . $t->number . ' — ' . $t->traveller() . ', ' . $t->destination, [
                [$this->acc('travel_expense'), $total, 0, null, null, $t->cost_center_id],
                [$this->acc('travel_advances'), 0, $fromAdvance, null, 'Аконтација'],
                [$this->acc('travel_payable'), 0, $total - $fromAdvance, null, $t->traveller()],
            ]);
        }

        return $out;
    }

    /** Курсна разлика: позитивна (775) или негативна (475) */
    private function fxLine(array &$lines, float $diff): void
    {
        $diff = round($diff, 2);
        if ($diff > 0.005) {
            $lines[] = [$this->acc('fx_gain'), 0, $diff, null, 'Позитивна курсна разлика'];
        } elseif ($diff < -0.005) {
            $lines[] = [$this->acc('fx_loss'), -$diff, 0, null, 'Негативна курсна разлика'];
        }
    }

    /** Документи означени „платено“ рачно, без ставка од извод — се книжат како наплата во готово */
    private function manualPayments(User $user): array
    {
        $out = [];
        foreach (PaymentAllocation::where('user_id', $user->id)->whereNull('source_type')->with('document')->get() as $a) {
            $doc = $a->document;
            if (!$doc) {
                continue;
            }
            $date = $a->date->toDateString();
            if ($a->document_type === 'invoice') {
                $amount = $this->mkd((float) $a->amount, $doc->currency ?? 'MKD', $date);
                $out[] = $this->entry($date, 'manual_payment', "alloc:{$a->id}", 'Наплата (рачно означено) — фактура ' . $doc->invoice_number, [
                    [$this->acc('cash'), $amount, 0],
                    [$this->acc('customers'), 0, $amount, $doc->client_id],
                ]);
            } elseif ($a->document_type === 'incoming_invoice') {
                $amount = $this->mkd((float) $a->amount, $doc->currency ?? 'MKD', $date);
                $out[] = $this->entry($date, 'manual_payment', "alloc:{$a->id}", 'Плаќање (рачно означено) — влезна фактура ' . $doc->invoice_number, [
                    [$this->acc('suppliers'), $amount, 0, $doc->client_id],
                    [$this->acc('cash'), 0, $amount],
                ]);
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- helpers

    private function entry(string $date, string $docType, string $key, string $description, array $lines): array
    {
        return ['date' => $date, 'doc_type' => $docType, 'key' => $key, 'description' => $description, 'lines' => $lines];
    }

    /** Drop zero lines; a rounding difference under 1 ден. goes to the largest line so the налог balances */
    private function balance(array $e): array
    {
        $lines = array_values(array_filter(array_map(fn ($l) => [$l[0], round((float) $l[1], 2), round((float) $l[2], 2), $l[3] ?? null, $l[4] ?? null, $l[5] ?? null], $e['lines']),
            fn ($l) => abs($l[1]) > 0.004 || abs($l[2]) > 0.004));
        if (!$lines) {
            return [];
        }
        $diff = round(array_sum(array_column($lines, 1)) - array_sum(array_column($lines, 2)), 2);
        if (abs($diff) >= 0.01) {
            if (abs($diff) > 1) {
                $this->warnings[] = "{$e['description']}: неизбалансиран налог ({$diff})";
            }
            // Put the difference on the largest credit (or debit) line
            $col = $diff > 0 ? 2 : 1;
            $idx = array_keys(array_column($lines, $col), max(array_column($lines, $col)))[0];
            $lines[$idx][$col] = round($lines[$idx][$col] + abs($diff), 2);
        }

        return $lines;
    }

    private function acc(string $key): string
    {
        return (string) ($this->map[$key] ?? $key);
    }

    private function mkd(float $amount, string $currency, string $date): float
    {
        if ($currency === 'MKD' || $amount == 0.0) {
            return round($amount, 2);
        }

        return round($this->fx->convert($amount, $currency, 'MKD', $date), 2);
    }

    /** Уплата до буџетот (Трезор на РСМ) — данок по е-ПДД */
    private function isTreasuryPayment(BankTransaction $tx): bool
    {
        return str_starts_with(preg_replace('/\D/', '', (string) $tx->counterparty_account), '100000000063')
            || str_contains(mb_strtolower((string) $tx->counterparty_name), 'трезор');
    }

    /** Договорот чиешто лице е примачот на исплатата (по сметка, па по име) */
    private function contractForPayee($contracts, BankTransaction $tx): ?\App\Models\ServiceContract
    {
        $account = preg_replace('/\D/', '', (string) $tx->counterparty_account);
        $name = mb_strtolower(trim((string) $tx->counterparty_name));
        foreach ($contracts as $k) {
            $person = $k->person ?? null;
            $personAccount = preg_replace('/\D/', '', (string) ($person?->bank_account));
            if ($account !== '' && $personAccount !== '' && (str_ends_with($personAccount, $account) || str_ends_with($account, $personAccount))) {
                return $k;
            }
        }
        foreach ($contracts as $k) {
            if ($name !== '' && mb_strtolower(trim((string) ($k->person?->name))) === $name) {
                return $k;
            }
        }

        return null;
    }
}

