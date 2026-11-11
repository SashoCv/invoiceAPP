<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ProformaInvoice;
use App\Models\Offer;
use App\Models\GoodsIssue;
use App\Models\GoodsReceipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Spatie\Browsershot\Browsershot;
use Illuminate\Support\Str;

class PdfService
{
    /**
     * Currency symbols
     */
    protected array $currencySymbols = [
        'MKD' => 'ден.',
        'EUR' => '€',
        'USD' => '$',
        'GBP' => '£',
        'CHF' => 'CHF',
    ];

    /**
     * Generate PDF for an invoice
     */
    public function generateInvoicePdf(Invoice $invoice): string
    {
        $invoice->load(['client', 'branch', 'items.article:id,unit', 'user.agency', 'user.bankAccounts', 'related', 'advances.advanceInvoice']);
        $this->applySnapshot($invoice);

        $template = $invoice->user->invoice_template ?? 'classic';
        $bankAccount = $this->getDefaultBankAccount($invoice->user, $invoice->currency);

        // Јазик на документот (фактура кон странство: англиски или двојазично)
        \App\Support\DocumentLabels::use($invoice->language);
        $title = match ($invoice->document_type) {
            'advance' => 'АВАНСНА ФАКТУРА',
            'credit_note' => 'КНИЖНО ОДОБРЕНИЕ',
            'debit_note' => 'КНИЖНО ЗАДОЛЖЕНИЕ',
            'storno' => 'СТОРНО ФАКТУРА',
            default => 'ФАКТУРА',
        };

        // Странски купувач: основ за ослободување од ДДВ, противвредност во денари, SWIFT
        $foreign = null;
        if ($invoice->client?->is_foreign) {
            $rate = $invoice->currency !== 'MKD' ? $this->invoiceRate($invoice, $invoice->issue_date->toDateString()) : 0;
            $foreign = [
                'buyer' => collect([$invoice->client->company ?: $invoice->client->name, $invoice->client->country,
                    $invoice->client->tax_number ? doc_label('ДДВ број:') . ' ' . $invoice->client->tax_number : null])->filter()->implode(', '),
                'note' => Invoice::exemptionNote($invoice->vat_exemption ?: 'export_goods', $invoice->language),
                'rate' => $rate,
                'mkd' => $rate > 0 ? round((float) $invoice->total * $rate, 2) : null,
                'date' => $invoice->issue_date->format('d.m.Y'),
                'swift' => $bankAccount?->swift,
                'iban' => $bankAccount?->iban,
            ];
        }

        $data = [
            'type' => 'invoice',
            'template' => $template,
            'title' => doc_label($title) . ' ' . $invoice->invoice_number,
            // Нацрт: јасно означен, за да не се испрати како издадена фактура
            'docTitle' => ($invoice->isDraft() ? doc_label('НАЦРТ') . ' — ' : '') . doc_label($title),
            'docNumber' => $invoice->invoice_number,
            'issueDate' => $invoice->issue_date?->format('d.m.Y'),
            'dueDate' => $invoice->due_date?->format('d.m.Y'),
            'dueDateLabel' => doc_label('Датум на доспевање'),
            'currency' => $invoice->currency,
            'currencySymbol' => $this->currencySymbols[$invoice->currency] ?? $invoice->currency,
            'subtotal' => $invoice->subtotal,
            'taxAmount' => $invoice->tax_amount,
            'total' => $invoice->total,
            'totalDecimals' => $invoice->currency === 'MKD' ? 0 : 2,
            // Не-обврзник: задолжителна напомена дека издавачот не е регистриран за ДДВ
            // „Повикување на број“ = број на фактурата, за автоматско поврзување на уплатата од изводот
            'notes' => trim(implode("\n", array_filter([
                $this->issuerIsPayer($invoice) ? null : __('vat.non_payer_invoice_note', [], 'mk'),
                $invoice->related ? doc_label('Кон фактура') . ' ' . $invoice->related->invoice_number . ' (' . $invoice->related->issue_date->format('d.m.Y') . ')' : null,
                $invoice->isReverseCharge() ? __('documents.regime_' . $invoice->vat_regime . '_note', [], 'mk') : null,
                $invoice->advances->isNotEmpty() ? doc_label('Одбиен аванс') . ': ' . number_format((float) $invoice->advances->sum('amount'), 2, ',', '.') . ' ' . $invoice->currency
                    . ' — ' . doc_label('За плаќање') . ': ' . number_format($invoice->payable, 2, ',', '.') . ' ' . $invoice->currency : null,
                doc_label('Повикување на број:') . ' ' . $invoice->invoice_number,
                $invoice->notes,
            ]))),
            'foreign' => $foreign,
            'legal' => $this->legalBlock($invoice, $foreign),
            'client' => $invoice->client,
            'branch' => $invoice->branch,
            'agency' => $invoice->user->agency,
            'items' => $invoice->items,
            'bankAccount' => $bankAccount,
            // е-Фактура: EUID и QR линк од УЈП
            'efaktura' => $invoice->efaktura_id ? [
                'euid' => $invoice->efaktura_id,
                'link' => $invoice->efaktura_qr_link,
                'received' => $invoice->efaktura_sent_at?->format('d.m.Y H:i'),
                'qr' => $invoice->efaktura_qr_link ? (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions(['outputBase64' => true, 'outputType' => 'svg'])))->render($invoice->efaktura_qr_link) : null,
            ] : null,
        ];

        try {
            return $this->generatePdf($data, "invoice_{$invoice->id}");
        } finally {
            \App\Support\DocumentLabels::use('mk');
        }
    }

    /**
     * Задолжителни елементи по ЗДДВ чл. 53 ст. 10 што се печатат во секој шаблон:
     * место на издавање, датум на промет, ДДВ број / ЕДБ и ЕМБС на издавачот, основица и ДДВ
     * по стапка, денарска противвредност кај фактура во девизи и овластено лице.
     */
    /**
     * Издадена фактура се печати со податоците од моментот на издавање (фиксна копија), не со
     * тековните податоци на фирмата и партнерот. Објектите се клонираат — моделите во базата не се менуваат.
     */
    private function applySnapshot(Invoice $invoice): void
    {
        $snap = $invoice->snapshot;
        if (!$snap || $invoice->status === 'draft') {
            return;
        }
        if (!empty($snap['agency']) && $invoice->user?->agency) {
            $user = clone $invoice->user;
            $user->setRelation('agency', (clone $invoice->user->agency)->forceFill($snap['agency']));
            $invoice->setRelation('user', $user);
        }
        if (!empty($snap['client']) && $invoice->client) {
            $invoice->setRelation('client', (clone $invoice->client)->forceFill($snap['client']));
        }
    }

    /** ДДВ обврзник на денот на издавање: од снимката, инаку пресметано од сегашните податоци */
    private function issuerIsPayer(Invoice $invoice): bool
    {
        if ($invoice->status !== 'draft' && isset($invoice->snapshot['vat_payer'])) {
            return (bool) $invoice->snapshot['vat_payer'];
        }

        return \App\Services\Accounting\VatService::isPayerOn($invoice->user->agency, $invoice->issue_date);
    }

    /** Курс за денарска противвредност: зачуваниот при издавање, инаку на НБРМ за датумот */
    private function invoiceRate(Invoice $invoice, string $date): float
    {
        if (!empty($invoice->snapshot['rate']) && $invoice->status !== 'draft') {
            return (float) $invoice->snapshot['rate'];
        }

        return (float) ((new \App\Services\CurrencyConverter())->getRate($invoice->currency, $date) ?? 0);
    }

    private function legalBlock(Invoice $invoice, ?array $foreign): array
    {
        $agency = $invoice->user->agency;
        $payer = $this->issuerIsPayer($invoice);
        $edb = $agency?->tax_number ? preg_replace('/^MK/i', '', $agency->tax_number) : null;

        $byRate = [];
        foreach ($invoice->items as $item) {
            $net = (float) $item->quantity * (float) $item->unit_price
                * (1 - (float) $item->discount / 100) * (1 - (float) ($item->additional_discount ?? 0) / 100);
            $rate = (int) round((float) $item->tax_rate);
            $byRate[$rate] ??= ['base' => 0.0, 'vat' => 0.0];
            $byRate[$rate]['base'] += $net;
            $byRate[$rate]['vat'] += $net * $rate / 100;
        }
        krsort($byRate);

        // Домашна фактура во девизи: ДДВ се искажува и во денари (чл. 53 ст. 10 т. 8)
        $counter = null;
        if ($invoice->currency !== 'MKD' && !$foreign) {
            $rate = $this->invoiceRate($invoice, ($invoice->supply_date ?? $invoice->issue_date)->toDateString());
            if ($rate > 0) {
                $counter = [
                    'rate' => $rate,
                    'date' => ($invoice->supply_date ?? $invoice->issue_date)->format('d.m.Y'),
                    'base' => round((float) $invoice->subtotal * $rate, 2),
                    'vat' => round((float) $invoice->tax_amount * $rate, 2),
                    'total' => round((float) $invoice->total * $rate, 2),
                ];
            }
        }

        return [
            'place' => $agency?->city,
            'supplyDate' => ($invoice->supply_date ?? $invoice->issue_date)?->format('d.m.Y'),
            'vatNumber' => $payer && $edb ? 'MK' . $edb : null,
            'taxNumber' => $edb,
            'registrationNumber' => $agency?->registration_number,
            'authorizedPerson' => $agency?->authorized_person,
            'byRate' => $byRate,
            'counter' => $counter,
            'payer' => $payer,
            'draft' => $invoice->isDraft(),
        ];
    }

    /** Странски купувач: купувач со ДДВ број и противвредност во денари по курсот на НБРМ (и SWIFT / IBAN) */
    private function foreignBlock($client, string $currency, float $total, $date, $bankAccount, ?string $note = null): ?array
    {
        if (!$client?->is_foreign) {
            return null;
        }
        $rate = $currency !== 'MKD' ? (float) ((new \App\Services\CurrencyConverter())->getRate($currency, $date->toDateString()) ?? 0) : 0;

        return [
            'buyer' => collect([$client->company ?: $client->name, $client->country, $client->tax_number ? doc_label('ДДВ број:') . ' ' . $client->tax_number : null])->filter()->implode(', '),
            'note' => $note,
            'rate' => $rate,
            'mkd' => $rate > 0 ? round($total * $rate, 2) : null,
            'date' => $date->format('d.m.Y'),
            'swift' => $bankAccount?->swift,
            'iban' => $bankAccount?->iban,
        ];
    }

    /**
     * Generate PDF for a proforma invoice
     */
    public function generateProformaPdf(ProformaInvoice $proforma): string
    {
        $proforma->load(['client', 'branch', 'items', 'user.agency', 'user.bankAccounts']);

        $template = $proforma->user->proforma_template ?? $proforma->user->invoice_template ?? 'classic';
        $bankAccount = $this->getDefaultBankAccount($proforma->user, $proforma->currency);
        \App\Support\DocumentLabels::use($proforma->language);

        $data = [
            'type' => 'proforma',
            'template' => $template,
            'title' => doc_label('ПРОФАКТУРА') . ' ' . $proforma->proforma_number,
            'docTitle' => doc_label('ПРОФАКТУРА'),
            'docNumber' => $proforma->proforma_number,
            'issueDate' => $proforma->issue_date?->format('d.m.Y'),
            'dueDate' => $proforma->valid_until?->format('d.m.Y'),
            'dueDateLabel' => doc_label('Важи до'),
            'currency' => $proforma->currency,
            'currencySymbol' => $this->currencySymbols[$proforma->currency] ?? $proforma->currency,
            'subtotal' => $proforma->subtotal,
            'taxAmount' => $proforma->tax_amount,
            'total' => $proforma->total,
            'totalDecimals' => $proforma->currency === 'MKD' ? 0 : 2,
            'notes' => $proforma->notes,
            'client' => $proforma->client,
            'branch' => $proforma->branch,
            'agency' => $proforma->user->agency,
            'items' => $proforma->items,
            'bankAccount' => $bankAccount,
            'foreign' => $this->foreignBlock($proforma->client, $proforma->currency, (float) $proforma->total, $proforma->issue_date, $bankAccount),
        ];

        try {
            return $this->generatePdf($data, "proforma_{$proforma->id}");
        } finally {
            \App\Support\DocumentLabels::use('mk');
        }
    }

    /**
     * Generate PDF for an offer
     */
    public function generateOfferPdf(Offer $offer): string
    {
        $offer->load(['client', 'branch', 'items', 'user.agency', 'user.bankAccounts']);

        $template = $offer->user->offer_template ?? 'classic';
        \App\Support\DocumentLabels::use($offer->language);

        $data = [
            'type' => 'offer',
            'template' => $template,
            'title' => doc_label('ПОНУДА') . ' ' . $offer->offer_number,
            'docTitle' => doc_label('ПОНУДА'),
            'docNumber' => $offer->offer_number,
            'offerTitle' => $offer->title,
            'offerContent' => $offer->content,
            'hasItems' => $offer->has_items,
            'issueDate' => $offer->issue_date?->format('d.m.Y'),
            'dueDate' => $offer->valid_until?->format('d.m.Y'),
            'dueDateLabel' => doc_label('Важи до'),
            'currency' => $offer->currency,
            'currencySymbol' => $this->currencySymbols[$offer->currency] ?? $offer->currency,
            'subtotal' => $offer->subtotal,
            'taxAmount' => $offer->tax_amount,
            'total' => $offer->total,
            'totalDecimals' => $offer->currency === 'MKD' ? 0 : 2,
            'notes' => $offer->notes,
            'client' => $offer->client,
            'branch' => $offer->branch,
            'agency' => $offer->user->agency,
            'items' => $offer->has_items ? $offer->items : collect([]),
            'bankAccount' => null,
        ];

try {
            return $this->generatePdf($data, "offer_{$offer->id}");
        } finally {
            \App\Support\DocumentLabels::use('mk');
        }
    }

    /**
     * Generate PDF for a goods issue
     */
    public function generateGoodsIssuePdf(GoodsIssue $goodsIssue): string
    {
        $goodsIssue->load(['client', 'movements.article', 'user.agency']);

        $agency = $goodsIssue->user->agency;

        $items = $goodsIssue->movements->map(function ($movement) {
            $quantity = (float) $movement->quantity;
            $costPrice = (float) ($movement->cost_price ?? 0);
            $taxRate = (float) ($movement->tax_rate ?? 0);
            $base = $quantity * $costPrice;
            $vat = $base * $taxRate / 100;

            return [
                'name' => $movement->article->name ?? '-',
                'unit' => $movement->article->unit ?? '',
                'quantity' => $quantity,
                'quantity_before' => (float) $movement->quantity_before,
                'quantity_after' => (float) $movement->quantity_after,
                'cost_price' => $costPrice,
                'tax_rate' => $taxRate,
                'base' => $base,
                'vat' => $vat,
                'total' => $base + $vat,
            ];
        });

        $data = [
            'title' => 'Испратница ' . $goodsIssue->issue_number,
            'docTitle' => 'ИСПРАТНИЦА',
            'docNumber' => $goodsIssue->issue_number,
            'issueDate' => $goodsIssue->date?->format('d.m.Y'),
            'notes' => $goodsIssue->notes,
            'client' => $goodsIssue->client,
            'agency' => $agency,
            'items' => $items,
            'subtotal' => $items->sum('base'),
            'totalVat' => $items->sum('vat'),
            'grandTotal' => $items->sum('total'),
        ];

        return $this->generateGoodsIssuePdfFile($data, "goods_issue_{$goodsIssue->id}");
    }

    /**
     * Generate goods issue PDF using configured engine
     */
    protected function generateGoodsIssuePdfFile(array $data, string $filename): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/' . $filename . '_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.goods-issue', $data)->setPaper('a4');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.goods-issue-browsershot', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate a goods receipt (приемница) PDF.
     */
    public function generateGoodsReceiptPdf(GoodsReceipt $goodsReceipt): string
    {
        $goodsReceipt->load(['movements.article', 'user.agency']);

        $items = $goodsReceipt->movements->map(function ($movement) {
            $quantity = (float) $movement->quantity;
            $costPrice = (float) ($movement->cost_price ?? 0);
            $taxRate = (float) ($movement->tax_rate ?? 0);
            $base = $quantity * $costPrice;
            $vat = $base * $taxRate / 100;

            return [
                'name' => $movement->article->name ?? '-',
                'unit' => $movement->article->unit ?? '',
                'quantity' => $quantity,
                'cost_price' => $costPrice,
                'tax_rate' => $taxRate,
                'base' => $base,
                'vat' => $vat,
                'total' => $base + $vat,
            ];
        });

        $data = [
            'agency' => $goodsReceipt->user->agency,
            'docNumber' => $goodsReceipt->receipt_number,
            'receiptDate' => $goodsReceipt->date?->format('d.m.Y'),
            'notes' => $goodsReceipt->notes,
            'items' => $items,
            'subtotal' => $items->sum('base'),
            'totalVat' => $items->sum('vat'),
            'grandTotal' => $items->sum('total'),
        ];

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/goods_receipt_' . $goodsReceipt->id . '_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.goods-receipt', $data)->setPaper('a4');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.goods-receipt', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate an output calculation (Излезна калкулација) PDF for an invoice.
     *
     * Purchase cost per article is the weighted average cost from goods receipts
     * (SUM(cost_price*qty)/SUM(qty)) — the same basis as the profitability report.
     */
    public function generateOutputCalculationPdf(Invoice $invoice): string
    {
        $invoice->load(['items.article', 'items.bundle.bundleItems.article', 'client', 'user.agency']);

        // Набавна вредност per invoice line from the stock valuation (moving weighted
        // average on the invoice date) — the same figures as the accounting reports.
        // Lines without stock (services, untracked articles) have no purchase value.
        $lineCost = [];
        // Нивелација of this invoice in Образец ЕТ: full продажна вредност со ДДВ the goods
        // were carried at vs. what the invoice sold them for (informative, for tracing to ЕТ)
        $leveling = ['full' => 0.0, 'sold' => 0.0, 'amount' => 0.0];
        foreach (app(StockValuationService::class)->documentEvents($invoice->user_id, 'invoice:' . $invoice->id) as $e) {
            $lineCost[$e['line_id']] = ($lineCost[$e['line_id']] ?? 0) + $e['cost_value'];
            $leveling['full'] += $e['retail_value'];
            $leveling['sold'] += $e['sales_no_tax'] + $e['sales_tax'];
            $leveling['amount'] += $e['leveling'];
        }

        $rows = [];
        $tariffs = [];

        foreach ($invoice->items as $item) {
            $qty = (float) $item->quantity;
            $unitPrice = (float) $item->unit_price;       // selling price, без ДДВ
            $taxRate = (float) $item->tax_rate;
            $discountPct = (float) $item->discount;
            $additionalDiscountPct = (float) ($item->additional_discount ?? 0);

            if ($item->bundle) {
                $code = $item->code ?: ($item->bundle->code ?: ($item->bundle->sku ?? ''));
                $unit = 'компл.';
            } else {
                $code = $item->code ?: ($item->article->code ?? '');
                $unit = $item->article->unit ?? '';
            }

            $purchaseAmount = round($lineCost[$item->id] ?? 0, 2);   // набавна вредност, без ДДВ
            $avgCost = $qty > 0 ? $purchaseAmount / $qty : 0;         // набавна цена по единица
            $transferredTax = $purchaseAmount * $taxRate / 100;

            // Recompute from price/qty/discount/tax (same basis as InvoiceItem::booted)
            // so the calculation is always self-consistent regardless of stored totals.
            $grossNoTax = $qty * $unitPrice;
            $afterDiscount = $grossNoTax * (1 - $discountPct / 100);
            $salesNoTax = $afterDiscount * (1 - $additionalDiscountPct / 100); // продажна без ДДВ (по рабат)
            $discountAmount = $grossNoTax - $salesNoTax;
            $calcTax = $salesNoTax * $taxRate / 100;               // пресметан данок
            $salesWithTax = $salesNoTax + $calcTax;                // продажна со ДДВ (по рабат)
            $margin = $salesNoTax - $purchaseAmount;

            $row = [
                'code' => $code,
                'unit' => $unit,
                'name' => $item->description ?: ($item->bundle->name ?? $item->article->name ?? ''),
                'quantity' => $qty,
                'purchase_unit' => $avgCost,
                'purchase_amount' => round($purchaseAmount, 2),
                'transferred_tax' => round($transferredTax, 2),
                'discount' => round($discountAmount, 2),
                'sales_unit' => round($unitPrice * (1 + $taxRate / 100), 2),
                'sales_amount' => round($salesWithTax, 2),
                'calc_tax' => round($calcTax, 2),
                'margin' => round($margin, 2),
                'tax_rate' => $taxRate,
            ];
            $rows[] = $row;

            // Accumulate the tariff summary from the rounded row values so the
            // summary totals reconcile exactly with the line-item totals.
            $key = (string) $taxRate;
            if (!isset($tariffs[$key])) {
                $tariffs[$key] = [
                    'rate' => $taxRate,
                    'purchase_amount' => 0,
                    'discount' => 0,
                    'sales_no_tax' => 0,
                    'tax' => 0,
                    'sales_with_tax' => 0,
                    'margin' => 0,
                ];
            }
            $tariffs[$key]['purchase_amount'] += $row['purchase_amount'];
            $tariffs[$key]['discount'] += $row['discount'];
            $tariffs[$key]['sales_no_tax'] += $row['sales_amount'] - $row['calc_tax'];
            $tariffs[$key]['tax'] += $row['calc_tax'];
            $tariffs[$key]['sales_with_tax'] += $row['sales_amount'];
            $tariffs[$key]['margin'] += $row['margin'];
        }

        ksort($tariffs);

        $totals = [
            'purchase_amount' => round(array_sum(array_column($rows, 'purchase_amount')), 2),
            'transferred_tax' => round(array_sum(array_column($rows, 'transferred_tax')), 2),
            'discount' => round(array_sum(array_column($rows, 'discount')), 2),
            'sales_amount' => round(array_sum(array_column($rows, 'sales_amount')), 2),
            'calc_tax' => round(array_sum(array_column($rows, 'calc_tax')), 2),
            'margin' => round(array_sum(array_column($rows, 'margin')), 2),
        ];

        $data = [
            'agency' => $invoice->user->agency,
            'calcNumber' => sprintf('%04d', $invoice->id),
            'documentNumber' => $invoice->invoice_number,
            'date' => $invoice->issue_date?->format('d.m.Y'),
            'client' => $invoice->client,
            'rows' => $rows,
            'tariffs' => array_values($tariffs),
            'totals' => $totals,
            'leveling' => array_map(fn ($v) => round($v, 2), $leveling),
            'levelingNumber' => app(StockValuationService::class)->levelingNumbers($invoice->user_id)[$invoice->issue_date?->toDateString()] ?? null,
            'levelingDate' => $invoice->issue_date?->format('d.m.Y'),
        ];

        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/output_calculation_' . $invoice->id . '_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.output-calculation', $data)->setPaper('a4', 'landscape');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.output-calculation', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->landscape()
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate the daily financial report (дневна продажба на артикли) PDF.
     */
    public function generateDailyFinancialReportPdf(array $data): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/daily_financial_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.daily-financial-report', $data)->setPaper('a4', 'landscape');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.daily-financial-report', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->landscape()
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate the daily price-leveling record PDF (Записник за нивелација).
     */
    public function generateLevelingPdf(array $data): string
    {
        return $this->renderLandscapePdf('pdf.leveling', $data, 'leveling');
    }

    /**
     * Generate the Образец МЕТГ (материјална евиденција во трговија на големо) PDF for one article.
     */
    public function generateMetgPdf(array $data): string
    {
        return $this->renderLandscapePdf('pdf.metg', $data, 'metg');
    }

    /**
     * Generate the Приемен лист во трговија на мало (Образец ПЛТ) PDF for a goods receipt.
     */
    public function generatePltPdf(array $data): string
    {
        return $this->renderLandscapePdf('pdf.plt', $data, 'plt');
    }

    /**
     * Render a Blade view to an A4 landscape PDF with the configured engine.
     */
    /** Any form rendered from a blade view on portrait A4 (ДДВ-01, договори, налози…) */
    public function generateViewPdf(string $view, array $data, string $prefix): string
    {
        return $this->renderLandscapePdf($view, $data, $prefix, false);
    }

    private function renderLandscapePdf(string $view, array $data, string $prefix, bool $landscape = true): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/' . $prefix . '_' . Str::random(8) . '.pdf';

        if (config('app.pdf_engine', 'browsershot') === 'dompdf') {
            file_put_contents($pdfFile, Pdf::loadView($view, $data)->setPaper('a4', $landscape ? 'landscape' : 'portrait')->output());
            return $pdfFile;
        }

        $browsershot = Browsershot::html(view($view, $data)->render())
            ->format('A4')
            ->landscape($landscape)
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate the accounting report PDF (влезни / излезни калкулации, лагер по набавни цени).
     */
    public function generateAccountingReportPdf(array $data): string
    {
        return $this->renderLandscapePdf('pdf.accounting-report', $data, 'accounting_report');
    }

    /**
     * Generate the trade ledger (Образец ЕТ — Евиденција во трговија) PDF.
     */
    public function generateTradeLedgerPdf(array $data): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/trade_ledger_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.trade-ledger', $data)->setPaper('a4', 'landscape');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.trade-ledger', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->landscape()
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Generate an inventory (warehouse) list PDF.
     */
    public function generateInventoryPdf(array $data): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/inventory_list_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            $pdf = Pdf::loadView('pdf.inventory-list', $data)->setPaper('a4');
            file_put_contents($pdfFile, $pdf->output());
            return $pdfFile;
        }

        $html = view('pdf.inventory-list', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Get default bank account for currency
     */
    protected function getDefaultBankAccount($user, string $currency)
    {
        // First try to get default account with matching currency
        $account = $user->bankAccounts()
            ->where('currency', $currency)
            ->where('is_default', true)
            ->first();

        if ($account) {
            return $account;
        }

        // Try any account with matching currency
        $account = $user->bankAccounts()
            ->where('currency', $currency)
            ->first();

        if ($account) {
            return $account;
        }

        // Fall back to any default account
        return $user->bankAccounts()
            ->where('is_default', true)
            ->first();
    }

    /**
     * Generate PDF using configured engine (browsershot or dompdf)
     */
    protected function generatePdf(array $data, string $filename): string
    {
        $tempDir = storage_path('app/temp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $pdfFile = $tempDir . '/' . $filename . '_' . Str::random(8) . '.pdf';

        $engine = config('app.pdf_engine', 'browsershot');

        if ($engine === 'dompdf') {
            return $this->generateWithDompdf($data, $pdfFile);
        }

        return $this->generateWithBrowsershot($data, $pdfFile);
    }

    /**
     * Generate PDF using DomPDF
     */
    protected function generateWithDompdf(array $data, string $pdfFile): string
    {
        $pdf = Pdf::loadView('pdf.invoice', $data)
            ->setPaper('a4');

        file_put_contents($pdfFile, $pdf->output());

        return $pdfFile;
    }

    /**
     * Generate PDF using Browsershot (Puppeteer)
     */
    protected function generateWithBrowsershot(array $data, string $pdfFile): string
    {
        $html = view('pdf.browsershot', $data)->render();

        $browsershot = Browsershot::html($html)
            ->format('A4')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->timeout(60);

        if ($nodeBinary = config('app.node_binary')) {
            $browsershot->setNodeBinary($nodeBinary);
        }
        if ($npmBinary = config('app.npm_binary')) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $npmPath = base_path('node_modules');
        if (is_dir($npmPath)) {
            $browsershot->setNodeModulePath($npmPath);
        }

        $browsershot->save($pdfFile);

        return $pdfFile;
    }

    /**
     * Clean up temporary PDF file
     */
    public function cleanup(string $pdfPath): void
    {
        if (file_exists($pdfPath)) {
            unlink($pdfPath);
        }
    }
}
