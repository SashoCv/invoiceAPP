<?php

namespace App\Services;

use App\Models\ExchangeRate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Вреднување на залиха по набавни цени — подвижна пондерирана просечна цена (МСС 2).
 *
 * Builds a per-article stream of stock events from the documents themselves
 * (приемници, фактури, Shopify нарачки, испратници, попис корекции), replays it in
 * date order and values every output at the average cost on its date. Because every
 * event carries the rounded value that was added to / taken from the balance,
 * почетна + влез − излез = крајна holds to the denar for any period.
 *
 * The same replay also carries the stock at продажни цени со ДДВ (for Образец ЕТ):
 * goods enter at the retail price of their receipt and leave at the running average
 * retail price. The difference between that and what a sale actually brought in is
 * the нивелација of that sale (negative when sold at a discount).
 *
 * Фирма што не е ДДВ обврзник (на датумот на документот): ДДВ од добавувачот влегува во
 * набавната цена (нема претходен данок), а продажната цена нема ДДВ компонента.
 * Книжно одобрение и сторно со стока се негативни излези: стоката се враќа по цената по
 * која излегла со основната фактура, а нивелацијата на продажбата се поништува.
 */
class StockValuationService
{
    public const RETAIL_VAT = 18; // Shopify line prices are gross (со ДДВ)

    /** The shop's timezone (Shopify API times are converted to it) */
    public const BUSINESS_TZ = 'Europe/Skopje';

    public const INPUT_TYPES = ['opening', 'receipt', 'return', 'surplus'];
    public const OUTPUT_TYPES = ['invoice', 'shopify', 'issue', 'shortage', 'writeoff'];

    /** Outputs that leave below their продажна вредност and are levelled in ЕТ */
    public const LEVELED_TYPES = ['invoice', 'shopify', 'issue', 'shortage'];

    /** @var array<int, array> cached valued events per user */
    private array $cache = [];

    /**
     * All valued events for a user, in chronological order.
     * Each event: article_id, date, dir (in|out), doc_type, doc_key, qty, unit_cost,
     * cost_value, estimated, tax_rate, sales_no_tax, sales_tax, balance_qty, balance_value.
     */
    public function events(int $userId): array
    {
        return $this->cache[$userId] ??= $this->value($this->buildEvents($userId), $userId);
    }

    /**
     * Document header info keyed by doc_key.
     */
    public function documents(int $userId): array
    {
        $this->events($userId);

        return $this->documents[$userId] ?? [];
    }

    /** @var array<int, array> */
    private array $documents = [];

    /** @var array<int, array<int, float>> first known receipt cost per article */
    private array $firstCost = [];

    /** @var array<int, array<int, object>> id, code, name, unit, price, tax_rate, gross per article */
    private array $articleInfo = [];

    /** @var array<int, ?\App\Models\Agency> */
    private array $agencies = [];

    /** Is the company a VAT payer on the date (cached per user and day) */
    public function isPayer(int $userId, string $date): bool
    {
        static $cache = [];
        $this->agencies[$userId] ??= \App\Models\Agency::where('user_id', $userId)->first();
        if (($this->agencies[$userId]?->vat_status ?? 'payer') === 'payer' && !$this->agencies[$userId]?->vat_registered_from) {
            return true;
        }

        return $cache[$userId][$date] ??= \App\Services\Accounting\VatService::isPayerOn($this->agencies[$userId], $date);
    }

    // ─── Event building ────────────────────────────────────────────────

    private function buildEvents(int $userId): array
    {
        $events = [];
        $docs = [];

        $this->articleInfo[$userId] = DB::table('articles')->where('user_id', $userId)
            ->get(['id', 'code', 'name', 'unit', 'price', 'tax_rate', 'track_inventory'])
            ->each(fn ($a) => $a->gross = round((float) $a->price * (1 + (float) $a->tax_rate / 100), 4))
            ->keyBy('id')->all();

        $this->buildReceiptEvents($userId, $events, $docs);
        $this->buildManualEvents($userId, $events, $docs);
        $this->buildInvoiceEvents($userId, $events, $docs);
        $this->buildShopifyEvents($userId, $events, $docs);
        $this->buildIssueEvents($userId, $events, $docs);

        $this->documents[$userId] = $docs;

        // Chronological: date, inputs before outputs on the same day, then insertion order
        foreach ($events as $i => &$e) {
            $e['seq'] = $i;
        }
        unset($e);

        usort($events, function ($a, $b) {
            return [$a['date'], $a['dir'] === 'in' ? 0 : 1, $a['seq']]
                <=> [$b['date'], $b['dir'] === 'in' ? 0 : 1, $b['seq']];
        });

        return $events;
    }

    /**
     * Приемници, dated by the receipt date:
     *  - purchase → "receipt": at its purchase price plus its share of the зависни трошоци
     *    (транспорт, шпедиција, царина), allocated by line value (МСС 2)
     *  - opening → "opening" (почетна состојба / пренос) at the entered price
     *  - customer_return → "return": back into stock at the cost (and retail price) the
     *    goods left at on the linked invoice, otherwise at the running average
     * ДДВ на набавката is at the article's prescribed rate (ПЛТ кол. 7 = кол. 6 × кол. 8).
     */
    private function buildReceiptEvents(int $userId, array &$events, array &$docs): void
    {
        $rows = DB::table('stock_movements as sm')
            ->join('goods_receipts as gr', 'gr.id', '=', 'sm.reference_id')
            ->where('sm.user_id', $userId)
            ->where('sm.type', 'receipt')
            ->where('sm.reference_type', 'goods_receipt')
            ->leftJoin('clients as sup', 'sup.id', '=', 'gr.supplier_id')
            ->orderBy('gr.date')->orderBy('sm.id')
            ->get(['sm.id', 'sm.article_id', 'sm.quantity', 'sm.cost_price', 'sm.tax_rate', 'sm.retail_price',
                'gr.id as doc_id', 'gr.receipt_number', 'gr.date', 'gr.type as receipt_type', 'gr.invoice_id', 'gr.dependent_costs', 'gr.notes', 'gr.incoming_invoice_id',
                DB::raw('COALESCE(NULLIF(sup.company, ""), sup.name) as supplier_name')]);

        // Влезни фактури без ДДВ (добавувач што не е обврзник): кај не-обврзник нема ДДВ за додавање во набавната цена
        $noVatInvoices = DB::table('incoming_invoice_items')->whereIn('incoming_invoice_id', $rows->pluck('incoming_invoice_id')->filter()->unique())
            ->groupBy('incoming_invoice_id')->havingRaw('ABS(SUM(tax_amount)) < 0.005')->pluck('incoming_invoice_id')->flip();

        // Зависни трошоци as a share of each receipt's purchase value
        $netByReceipt = [];
        foreach ($rows as $r) {
            $netByReceipt[$r->doc_id] = ($netByReceipt[$r->doc_id] ?? 0) + abs((float) $r->quantity) * (float) $r->cost_price;
        }

        foreach ($rows as $r) {
            $key = 'receipt:' . $r->doc_id;
            $date = substr((string) $r->date, 0, 10);
            $docType = match ($r->receipt_type) {
                'customer_return' => 'return',
                'opening' => 'opening',
                default => 'receipt',
            };
            $docs[$key] ??= ['type' => $docType, 'id' => $r->doc_id, 'number' => $r->receipt_number, 'date' => $date, 'partner' => $r->supplier_name ?: $r->notes];

            $qty = abs((float) $r->quantity);
            $rate = (float) ($this->articleInfo[$userId][$r->article_id]->tax_rate ?? $r->tax_rate);

            if ($docType === 'return') {
                $events[] = $this->event($r->article_id, $date, 'in', 'return', $key, $qty, [
                    'tax_rate' => $rate,
                    'return_of' => $r->invoice_id ? 'invoice:' . $r->invoice_id : null,
                    'movement_id' => $r->id,
                ]);
                continue;
            }

            $net = $netByReceipt[$r->doc_id] ?? 0;
            $share = $net > 0 ? (float) $r->dependent_costs / $net : 0;
            $unitCost = round((float) $r->cost_price * (1 + $share), 4);
            // Не-обврзник: ДДВ на набавката е дел од набавната цена
            if (!$this->isPayer($userId, $date) && !($r->incoming_invoice_id && $noVatInvoices->has($r->incoming_invoice_id))) {
                $unitCost = round($unitCost * (1 + (float) $r->tax_rate / 100), 4);
            }

            if ($unitCost > 0) {
                $this->firstCost[$userId][$r->article_id] ??= $unitCost;
            }

            $events[] = $this->event($r->article_id, $date, 'in', $docType, $key, $qty, [
                'unit_cost' => $unitCost,
                'cost_given' => true,
                'tax_rate' => $rate,
                'retail_unit' => $r->retail_price !== null ? (float) $r->retail_price : $this->grossPrice($userId, $r->article_id, $date),
                'movement_id' => $r->id,
            ]);
        }
    }

    /**
     * Movements without a document: initial stock when tracking was enabled (почетна
     * состојба), manual receipts/issues and inventory-count adjustments (вишок/кусок),
     * Shopify refund restocks (поврат). Invoice restores are skipped — invoices are read
     * from the documents themselves.
     */
    private function buildManualEvents(int $userId, array &$events, array &$docs): void
    {
        $rows = DB::table('stock_movements')
            ->where('user_id', $userId)
            ->where(function ($q) {
                $q->where(function ($q) {
                    $q->whereIn('type', ['receipt', 'issue', 'adjustment'])->whereNull('reference_type');
                })->orWhere('reference_type', 'shopify_refund');
            })
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'article_id', 'type', 'quantity', 'cost_price', 'notes', 'created_at', 'document_date', 'reason', 'reference_type', 'reference_id']);

        foreach ($rows as $r) {
            $qty = (float) $r->quantity;
            if ($qty == 0.0) {
                continue;
            }

            // Legacy untagged restores (pre-migration safety net)
            if ($r->type === 'adjustment' && $r->notes
                && (str_starts_with($r->notes, 'Restored: invoice #') || str_starts_with($r->notes, 'Restored from bundle:'))) {
                continue;
            }

            // The date of the event (e.g. the inventory count) when it was entered with one
            $date = substr((string) ($r->document_date ?? $r->created_at), 0, 10);
            $dir = $qty > 0 ? 'in' : 'out';

            if ($r->reason && $r->reference_type === null) {
                $docType = match (true) {
                    $r->reason === 'opening' && $dir === 'in' => 'opening',
                    $r->reason === 'writeoff' && $dir === 'out' => 'writeoff',
                    default => $dir === 'in' ? 'surplus' : 'shortage',
                };
                $key = $docType . ':' . $date . ':' . $r->reason . ':' . md5((string) $r->notes);
                $number = $r->notes ?: null;
            } elseif ($r->reference_type === 'shopify_refund' || ($r->notes && str_starts_with($r->notes, 'Shopify refund for order '))) {
                $docType = 'return';
                $key = 'return:' . ($r->reference_id ?? $date);
                $number = $r->notes;
            } else {
                // Stock added in Магацин without a receipt — including the "Почетна залиха" row
                // written when an article is added to the warehouse — is a вишок / рачен влез,
                // not the company's opening stock
                $docType = $qty > 0 ? 'surplus' : 'shortage';
                $key = $docType . ':' . $date . ':' . md5((string) $r->notes);
                $number = in_array($r->notes, [trans('inventory.initial_stock', [], 'mk'), trans('inventory.initial_stock', [], 'en')], true)
                    ? 'Додадено во магацин'
                    : ($r->notes ?: null);
            }

            $docs[$key] ??= ['type' => $docType, 'id' => null, 'number' => $number, 'date' => $date, 'partner' => null];

            // A purchase price entered with a manual input is used as its cost, like a receipt's
            $costGiven = $dir === 'in' && $docType !== 'return' && (float) $r->cost_price > 0;

            $events[] = $this->event($r->article_id, $date, $dir, $docType, $key, abs($qty), [
                'estimated' => $docType === 'opening' && !$costGiven,
                'cost_given' => $costGiven,
                'unit_cost' => $costGiven ? (float) $r->cost_price : null,
                'movement_id' => $r->id,
            ]);
        }
    }

    /**
     * Фактури — current items of non-deleted, non-cancelled invoices. Tracked articles
     * directly; bundles broken into their tracked components, with the line's sales
     * value (без ДДВ / ДДВ) split across the components by their retail price.
     */
    private function buildInvoiceEvents(int $userId, array &$events, array &$docs): void
    {
        $tracked = collect($this->articleInfo[$userId])->filter(fn ($a) => $a->track_inventory)->map(fn () => true)->all();

        $components = DB::table('bundle_items')
            ->join('bundles', 'bundles.id', '=', 'bundle_items.bundle_id')
            ->where('bundles.user_id', $userId)
            ->get(['bundle_items.bundle_id', 'bundle_items.article_id', 'bundle_items.quantity'])
            ->groupBy('bundle_id');

        $items = DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->leftJoin('clients as c', 'c.id', '=', 'i.client_id')
            ->where('i.user_id', $userId)
            ->whereNull('i.deleted_at')
            ->whereNotIn('i.status', ['cancelled', 'draft'])
            ->whereNotIn('i.document_type', ['advance', 'debit_note'])
            ->where(fn ($q) => $q->whereNotNull('ii.article_id')->orWhereNotNull('ii.bundle_id'))
            ->orderBy('i.issue_date')->orderBy('i.id')->orderBy('ii.id')
            ->get([
                'ii.id as line_id', 'ii.article_id', 'ii.bundle_id', 'ii.quantity', 'ii.unit_price', 'ii.discount', 'ii.additional_discount', 'ii.tax_rate',
                'i.id as doc_id', 'i.invoice_number', 'i.issue_date', 'i.currency', 'i.total as invoice_total', 'c.company', 'c.name as client_name',
                'i.document_type', 'i.related_invoice_id',
            ]);

        foreach ($items as $it) {
            $lines = [];
            if ($it->article_id && isset($tracked[$it->article_id])) {
                $lines[] = [$it->article_id, (float) $it->quantity];
            } elseif ($it->bundle_id) {
                foreach ($components[$it->bundle_id] ?? [] as $comp) {
                    if (isset($tracked[$comp->article_id])) {
                        $lines[] = [$comp->article_id, (float) $comp->quantity * (float) $it->quantity];
                    }
                }
            }
            if (!$lines) {
                continue; // services / untracked goods are not stock outputs
            }

            $date = substr((string) $it->issue_date, 0, 10);
            $key = 'invoice:' . $it->doc_id;
            $docs[$key] ??= [
                'type' => 'invoice', 'id' => $it->doc_id, 'number' => $it->invoice_number, 'date' => $date,
                'partner' => $it->company ?: $it->client_name,
                'charged' => round((float) $it->invoice_total * $this->toMkdRate($it->currency, $date), 2),
            ];

            $rate = $this->toMkdRate($it->currency, $date);
            $base = self::invoiceLineBase((float) $it->quantity, (float) $it->unit_price, (float) $it->discount, (float) ($it->additional_discount ?? 0));
            $salesNoTax = round($base * $rate, 2);
            $salesTax = round($base * (float) $it->tax_rate / 100 * $rate, 2);

            foreach ($this->splitSales($userId, $lines, $salesNoTax, $salesTax) as [$articleId, $qty, $noTax, $tax]) {
                $events[] = $this->event($articleId, $date, 'out', 'invoice', $key, $qty, [
                    'sales_no_tax' => $noTax,
                    'sales_tax' => $tax,
                    'line_id' => $it->line_id,
                    // Негативна количина (книжно одобрение / сторно): стоката се враќа по цената од основната фактура
                    'return_of' => $qty < 0 && $it->related_invoice_id ? 'invoice:' . $it->related_invoice_id : null,
                ]);
            }
        }
    }

    /**
     * Е-трговија — Shopify orders. Quantities come from the deduction movements written
     * when the order was ingested (bundle composition at that moment); sales from the
     * mapped order lines (gross, 18% split out), bundles split across components by
     * retail price. Sales of an article are attached to its first movement in the order.
     */
    private function buildShopifyEvents(int $userId, array &$events, array &$docs): void
    {
        $orders = DB::table('shopify_orders')->where('user_id', $userId)
            ->get(['id', 'order_number', 'customer_name', 'ordered_at', 'currency', 'total_price'])->keyBy('id');

        $components = DB::table('bundle_items')
            ->join('bundles', 'bundles.id', '=', 'bundle_items.bundle_id')
            ->where('bundles.user_id', $userId)
            ->get(['bundle_items.bundle_id', 'bundle_items.article_id', 'bundle_items.quantity'])
            ->groupBy('bundle_id');

        $items = DB::table('shopify_order_items as oi')
            ->join('shopify_orders as o', 'o.id', '=', 'oi.shopify_order_id')
            ->where('o.user_id', $userId)
            ->where(fn ($q) => $q->whereNotNull('oi.article_id')->orWhereNotNull('oi.bundle_id'))
            ->get(['oi.shopify_order_id', 'oi.article_id', 'oi.bundle_id', 'oi.quantity', 'oi.price', 'oi.total_discount']);

        // [order_id][article_id] => gross sales (со ДДВ) of that article in the order
        $share = [];
        foreach ($items as $it) {
            $gross = (float) $it->quantity * (float) $it->price - (float) $it->total_discount;
            if ($it->article_id) {
                $lines = [[$it->article_id, (float) $it->quantity]];
            } else {
                $lines = [];
                foreach ($components[$it->bundle_id] ?? [] as $comp) {
                    $lines[] = [$comp->article_id, (float) $comp->quantity * (float) $it->quantity];
                }
            }
            foreach ($this->splitSales($userId, $lines, $gross, 0) as [$articleId, , $part]) {
                $share[$it->shopify_order_id][$articleId] = ($share[$it->shopify_order_id][$articleId] ?? 0) + $part;
            }
        }

        $moves = DB::table('stock_movements')
            ->where('user_id', $userId)
            ->where('reference_type', 'shopify_order')
            ->orderBy('reference_id')->orderBy('id')
            ->get(['article_id', 'quantity', 'reference_id']);

        $salesAttached = [];
        foreach ($moves as $m) {
            $order = $orders->get($m->reference_id);
            if (!$order) {
                continue;
            }

            $date = self::localDate($order->ordered_at);
            $key = 'shopify:' . $order->id;
            // charged = what the customer paid for the whole order (goods + достава и друго)
            $docs[$key] ??= ['type' => 'shopify', 'id' => $order->id, 'number' => $order->order_number, 'date' => $date, 'partner' => $order->customer_name,
                'charged' => round((float) $order->total_price * $this->toMkdRate($order->currency, $date), 2)];

            $extra = [];
            if (!isset($salesAttached[$order->id][$m->article_id])) {
                $salesAttached[$order->id][$m->article_id] = true;
                $gross = round((float) ($share[$order->id][$m->article_id] ?? 0) * $this->toMkdRate($order->currency, $date), 2);
                $noTax = $this->isPayer($userId, $date) ? round($gross / (1 + self::RETAIL_VAT / 100), 2) : $gross;
                $extra = ['sales_no_tax' => $noTax, 'sales_tax' => round($gross - $noTax, 2)];
            }

            $events[] = $this->event($m->article_id, $date, 'out', 'shopify', $key, abs((float) $m->quantity), $extra);
        }
    }

    /** Испратници — гратис, промоции, реклама. No sales value. */
    private function buildIssueEvents(int $userId, array &$events, array &$docs): void
    {
        $rows = DB::table('stock_movements as sm')
            ->join('goods_issues as gi', 'gi.id', '=', 'sm.reference_id')
            ->leftJoin('clients as c', 'c.id', '=', 'gi.client_id')
            ->where('sm.user_id', $userId)
            ->where('sm.reference_type', 'goods_issue')
            ->orderBy('gi.date')->orderBy('sm.id')
            ->get(['sm.article_id', 'sm.quantity', 'gi.id as doc_id', 'gi.issue_number', 'gi.date', 'gi.notes', 'c.company', 'c.name as client_name']);

        foreach ($rows as $r) {
            $date = substr((string) $r->date, 0, 10);
            $key = 'issue:' . $r->doc_id;
            $docs[$key] ??= [
                'type' => 'issue', 'id' => $r->doc_id, 'number' => $r->issue_number, 'date' => $date,
                'partner' => $r->company ?: ($r->client_name ?: $r->notes),
            ];

            $events[] = $this->event($r->article_id, $date, 'out', 'issue', $key, abs((float) $r->quantity));
        }
    }

    private function event(int $articleId, string $date, string $dir, string $docType, string $docKey, float $qty, array $extra = []): array
    {
        return array_merge([
            'article_id' => $articleId,
            'date' => $date,
            'dir' => $dir,
            'doc_type' => $docType,
            'doc_key' => $docKey,
            'qty' => $qty,
            'unit_cost' => null,
            'tax_rate' => 0.0,
            'estimated' => false,
            'sales_no_tax' => 0.0,
            'sales_tax' => 0.0,
            'retail_unit' => null,
            'cost_given' => false,
            'return_of' => null,
        ], $extra);
    }

    /**
     * Split a line's sales over its stock lines ([article_id, qty]) in proportion to
     * their retail value; the last line takes the rounding remainder so the parts add
     * up exactly. Returns [article_id, qty, no_tax, tax].
     */
    private function splitSales(int $userId, array $lines, float $noTax, float $tax): array
    {
        if (count($lines) === 1) {
            return [[$lines[0][0], $lines[0][1], round($noTax, 2), round($tax, 2)]];
        }

        $weights = array_map(fn ($l) => $l[1] * (float) ($this->articleInfo[$userId][$l[0]]->price ?? 0), $lines);
        $sum = array_sum($weights);
        if ($sum <= 0) {
            $weights = array_map(fn ($l) => $l[1], $lines);
            $sum = array_sum($weights) ?: 1;
        }

        $out = [];
        $restNoTax = round($noTax, 2);
        $restTax = round($tax, 2);
        $last = count($lines) - 1;
        foreach ($lines as $i => [$articleId, $qty]) {
            $partNoTax = $i === $last ? $restNoTax : round($noTax * $weights[$i] / $sum, 2);
            $partTax = $i === $last ? $restTax : round($tax * $weights[$i] / $sum, 2);
            $restNoTax = round($restNoTax - $partNoTax, 2);
            $restTax = round($restTax - $partTax, 2);
            $out[] = [$articleId, $qty, $partNoTax, $partTax];
        }

        return $out;
    }

    /** Продажна цена на артиклот: со ДДВ за обврзник, без ДДВ за не-обврзник на датумот */
    private function grossPrice(int $userId, int $articleId, ?string $date = null): float
    {
        if ($date && !$this->isPayer($userId, $date)) {
            return (float) ($this->articleInfo[$userId][$articleId]->price ?? 0);
        }

        return (float) ($this->articleInfo[$userId][$articleId]->gross ?? 0);
    }

    // ─── Valuation ─────────────────────────────────────────────────────

    /**
     * Moving weighted average replay. Receipts enter at their own cost; everything
     * else moves at the running average. When there is no average (no stock yet or
     * negative stock) the article's first receipt cost is used and flagged.
     *
     * In parallel the retail (продажна со ДДВ) balance: receipts enter at their stored
     * retail price, other inputs at the running retail average (or the article's
     * current price), outputs leave at the running retail average. For sales,
     * leveling = actual sale со ДДВ − retail value that left the stock.
     */
    private function value(array $events, int $userId): array
    {
        $qty = [];
        $val = [];
        $rval = [];

        // Unit cost / retail price each invoice took its goods out at — a customer return
        // linked to that invoice comes back at exactly those
        $outUnits = [];

        foreach ($events as &$e) {
            $a = $e['article_id'];
            $q = $qty[$a] ?? 0.0;
            $v = $val[$a] ?? 0.0;
            $rv = $rval[$a] ?? 0.0;

            $returned = !empty($e['return_of']) ? ($outUnits[$e['return_of']][$a] ?? null) : null;
            if ($returned) {
                $e['unit_cost'] = $returned['cost'];
                $e['retail_unit'] = $returned['retail'];
                $e['cost_given'] = true;
            }

            if ($e['doc_type'] === 'receipt' || $e['cost_given']) {
                $unit = (float) $e['unit_cost'];
            } elseif ($q > 0 && $v > 0) {
                $unit = $v / $q;
            } else {
                $unit = $this->firstCost[$userId][$a] ?? 0.0;
                $e['estimated'] = true;
            }

            if ($e['retail_unit'] !== null) {
                $retailUnit = (float) $e['retail_unit'];
            } elseif ($q > 0 && $rv > 0) {
                $retailUnit = $rv / $q;
            } else {
                $retailUnit = $this->grossPrice($userId, $a, $e['date']);
            }

            // Taking out the whole remaining stock takes out the whole value — no residual cents
            $emptiesStock = $e['dir'] === 'out' && $e['qty'] > 0 && abs($q - $e['qty']) < 0.00001;

            if ($e['dir'] === 'in') {
                $cost = round($e['qty'] * $unit, 2);
                $retail = round($e['qty'] * $retailUnit, 2);
                $q += $e['qty'];
                $v = round($v + $cost, 2);
                $rv = round($rv + $retail, 2);
            } else {
                $cost = $emptiesStock ? $v : round($e['qty'] * $unit, 2);
                $retail = $emptiesStock ? $rv : round($e['qty'] * $retailUnit, 2);
                $q -= $e['qty'];
                $v = round($v - $cost, 2);
                $rv = round($rv - $retail, 2);
            }

            $e['unit_cost'] = round($unit, 4);
            $e['cost_value'] = $cost;
            $e['retail_unit'] = round($retailUnit, 4);
            $e['retail_value'] = $retail;

            // Испратница (промоции, гратис) and кусок: go out at набавна вредност + ДДВ (the base
            // for ДДВ on free supplies); the gap to their продажна вредност is levelled
            if (in_array($e['doc_type'], ['issue', 'shortage'], true)) {
                $rate = $this->isPayer($userId, $e['date']) ? (float) ($this->articleInfo[$userId][$a]->tax_rate ?? 0) : 0.0;
                $e['sales_no_tax'] = $cost;
                $e['sales_tax'] = round($cost * $rate / 100, 2);
                // Стапката мора да оди со настанот: ДДВ-04 и книжењето ја читаат од тука
                // (порано остануваше 0, па ДДВ на бесплатниот промет беше секогаш 0 — STK-01)
                $e['tax_rate'] = $rate;
            }

            $e['leveling'] = in_array($e['doc_type'], self::LEVELED_TYPES, true)
                ? round($e['sales_no_tax'] + $e['sales_tax'] - $retail, 2)
                : 0.0;
            $e['balance_qty'] = $q;
            $e['balance_value'] = $v;
            $e['balance_retail'] = $rv;

            if ($e['doc_type'] === 'invoice' && $e['qty'] > 0) {
                $outUnits[$e['doc_key']][$a] = ['cost' => $e['cost_value'] / $e['qty'], 'retail' => $e['retail_value'] / $e['qty']];
            }

            $qty[$a] = $q;
            $val[$a] = $v;
            $rval[$a] = $rv;
        }
        unset($e);

        return $events;
    }

    // ─── Period queries ────────────────────────────────────────────────

    /**
     * Opening balance per article just before $from (qty/value keyed by article_id).
     */
    public function balancesBefore(int $userId, string $date): array
    {
        $bal = [];
        foreach ($this->events($userId) as $e) {
            if ($e['date'] >= $date) {
                break;
            }
            $bal[$e['article_id']] = ['qty' => $e['balance_qty'], 'value' => $e['balance_value'], 'retail' => $e['balance_retail']];
        }

        return $bal;
    }

    /**
     * Closing balance per article at end of $date (inclusive).
     */
    public function balancesAt(int $userId, string $date): array
    {
        $bal = [];
        foreach ($this->events($userId) as $e) {
            if ($e['date'] > $date) {
                break;
            }
            $bal[$e['article_id']] = ['qty' => $e['balance_qty'], 'value' => $e['balance_value'], 'retail' => $e['balance_retail']];
        }

        return $bal;
    }

    /**
     * Events within [from, to] (Y-m-d strings, inclusive).
     */
    public function eventsBetween(int $userId, string $from, string $to): array
    {
        return array_values(array_filter(
            $this->events($userId),
            fn ($e) => $e['date'] >= $from && $e['date'] <= $to
        ));
    }

    /**
     * Known набавна цена of an article on a date: the moving average if there is stock,
     * otherwise its first receipt cost; null when the article has never had a cost.
     */
    public function knownUnitCost(int $userId, int $articleId, string $date): ?float
    {
        $bal = $this->balancesAt($userId, $date)[$articleId] ?? null;
        if ($bal && $bal['qty'] > 0 && $bal['value'] > 0) {
            return round($bal['value'] / $bal['qty'], 4);
        }
        $first = $this->firstCost[$userId][$articleId] ?? null;

        return $first > 0 ? (float) $first : null;
    }

    /**
     * Sequential number of each day's записник за нивелација within its year
     * ("1/2026", "2/2026", …), keyed by date.
     */
    public function levelingNumbers(int $userId): array
    {
        $days = [];
        foreach ($this->events($userId) as $e) {
            if (in_array($e['doc_type'], self::LEVELED_TYPES, true) && abs($e['leveling']) >= 0.005) {
                $days[$e['date']] = true;
            }
        }
        ksort($days);

        $numbers = [];
        $seq = [];
        foreach (array_keys($days) as $date) {
            $year = substr($date, 0, 4);
            $seq[$year] = ($seq[$year] ?? 0) + 1;
            $numbers[$date] = $seq[$year] . '/' . $year;
        }

        return $numbers;
    }

    /**
     * Valued events of one document (e.g. "invoice:12"), in replay order.
     */
    public function documentEvents(int $userId, string $docKey): array
    {
        return array_values(array_filter($this->events($userId), fn ($e) => $e['doc_key'] === $docKey));
    }

    /**
     * Articles whose replayed quantity differs from the live stock_quantity.
     */
    public function reconcile(int $userId): array
    {
        $computed = [];
        foreach ($this->events($userId) as $e) {
            $computed[$e['article_id']] = $e['balance_qty'];
        }

        $articles = DB::table('articles')->where('user_id', $userId)
            ->where(fn ($q) => $q->where('track_inventory', true)->orWhereIn('id', array_keys($computed)))
            ->get(['id', 'code', 'name', 'stock_quantity', 'track_inventory']);

        $out = [];
        foreach ($articles as $a) {
            $calc = round($computed[$a->id] ?? 0, 2);
            $live = $a->track_inventory ? round((float) $a->stock_quantity, 2) : 0.0;
            if (abs($calc - $live) > 0.001) {
                $out[] = ['article_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'computed' => $calc, 'actual' => $live];
            }
        }

        return $out;
    }

    // ─── Helpers ───────────────────────────────────────────────────────

    /**
     * Net line amount (без ДДВ) — same basis as InvoiceItem::booted().
     */
    public static function invoiceLineBase(float $qty, float $unitPrice, float $discount, float $additionalDiscount): float
    {
        return round($qty * $unitPrice * (1 - $discount / 100) * (1 - $additionalDiscount / 100), 2);
    }

    /** @var array<string, float> */
    private array $rateCache = [];

    private function toMkdRate(?string $currency, string $date): float
    {
        if (!$currency || $currency === 'MKD') {
            return 1.0;
        }

        return $this->rateCache[$currency . $date] ??= (ExchangeRate::getRate($currency, $date) ?? (function () use ($currency, $date) {
            \Illuminate\Support\Facades\Log::warning('No NBRM rate, using 1.0', ['currency' => $currency, 'date' => $date]);

            return 1.0;
        })());
    }

    /**
     * Calendar date of a Shopify order. ordered_at holds the shop's local (Macedonian)
     * wall-clock time — Shopify sends created_at with the shop's offset and it is stored
     * without conversion — so the date is simply its first 10 characters.
     */
    public static function localDate($timestamp): string
    {
        return substr((string) $timestamp, 0, 10);
    }

    /**
     * Bounds of the calendar days [from, to] for filtering ordered_at (local wall-clock time).
     */
    public static function dayRange($from, $to): array
    {
        return [
            Carbon::parse(substr((string) $from, 0, 10))->startOfDay(),
            Carbon::parse(substr((string) $to, 0, 10))->endOfDay(),
        ];
    }

    public static function monthKey(string $date): string
    {
        return substr($date, 0, 7);
    }

    public static function monthLabel(string $monthKey): string
    {
        return Carbon::createFromFormat('Y-m-d', $monthKey . '-01')->format('m.Y');
    }
}
