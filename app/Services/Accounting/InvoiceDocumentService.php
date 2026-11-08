<?php

namespace App\Services\Accounting;

use App\Models\Article;
use App\Models\Bundle;
use App\Models\Invoice;
use App\Models\InvoiceAdvance;
use App\Models\PaymentAllocation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Документи кон фактура, наместо менување или бришење на издадена фактура:
 *  - сторно: целосна негативна копија на фактурата (црвено сторно), со причина од шифрарникот на УЈП;
 *  - книжно одобрение: намалување (поврат на стока, попуст, грешка во цена) — ставките се со негативна количина;
 *  - книжно задолжение: дополнително задолжување на купувачот;
 *  - авансна фактура: ДДВ на примен аванс; во конечната фактура авансот се одбива.
 * Сите се во истата нумерација со фактурите (со префикс АФ / КО / КЗ / СТ). Негативните документи
 * автоматски се пребиваат со отвореното салдо на основната фактура.
 */
class InvoiceDocumentService
{
    public function __construct(private PaymentService $payments)
    {
    }

    /** Сторно на цела фактура: истите ставки со негативна количина, враќање на стоката */
    public function storno(User $user, Invoice $original, string $date, string $reasonCode, ?string $reason = null): Invoice
    {
        if ($original->document_type === 'storno' || $original->isStornoed() || $original->status === 'cancelled') {
            throw new RuntimeException(__('documents.storno_not_allowed'));
        }
        $original->loadMissing('items');

        return DB::transaction(function () use ($user, $original, $date, $reasonCode, $reason) {
            $storno = $this->createDocument($user, 'storno', $original, $date, [
                'client_id' => $original->client_id, 'branch_id' => $original->branch_id, 'currency' => $original->currency,
                'vat_regime' => $original->vat_regime, 'cost_center_id' => $original->cost_center_id,
                'reason_code' => $reasonCode, 'reason' => $reason,
                'notes' => trim('Сторно на ' . mb_strtolower($original->documentLabel()) . ' ' . $original->invoice_number . ' од ' . $original->issue_date->format('d.m.Y') . ($reason ? ". {$reason}" : '')),
            ], $original->items->map(fn ($i) => [
                'description' => $i->description, 'code' => $i->code, 'quantity' => -abs((float) $i->quantity), 'unit_price' => (float) $i->unit_price,
                'tax_rate' => (float) $i->tax_rate, 'discount' => (float) $i->discount, 'additional_discount' => (float) ($i->additional_discount ?? 0),
                'article_id' => $i->article_id, 'bundle_id' => $i->bundle_id,
            ])->all());

            // Авансите одбиени во сторнираната фактура повторно се слободни
            InvoiceAdvance::where('invoice_id', $original->id)->get()->each(function (InvoiceAdvance $a) {
                PaymentAllocation::where('document_type', 'invoice')->where('document_id', $a->invoice_id)
                    ->where('source_type', 'invoice')->where('source_id', $a->advance_invoice_id)->where('kind', 'advance')->delete();
                $a->delete();
            });
            $this->payments->refresh($original);
            $this->offset($user, $original, $storno);

            return $storno;
        });
    }

    /**
     * Книжно одобрение / задолжение. $lines: description, quantity (позитивна), unit_price, tax_rate,
     * discount, article_id / bundle_id (за поврат на стока). Одобрението се чува со негативна количина.
     */
    public function note(User $user, string $type, ?Invoice $original, array $data, array $lines): Invoice
    {
        if (!in_array($type, ['credit_note', 'debit_note'], true)) {
            throw new RuntimeException('Unknown note type');
        }
        $sign = $type === 'credit_note' ? -1 : 1;

        return DB::transaction(function () use ($user, $type, $original, $data, $lines, $sign) {
            $note = $this->createDocument($user, $type, $original, $data['issue_date'], [
                'client_id' => $original?->client_id ?? $data['client_id'], 'branch_id' => $original?->branch_id,
                'currency' => $original?->currency ?? $data['currency'], 'vat_regime' => $original?->vat_regime ?? 'standard',
                'cost_center_id' => $original?->cost_center_id ?? ($data['cost_center_id'] ?? null),
                'due_date' => $data['due_date'] ?? $data['issue_date'], 'reason_code' => $data['reason_code'] ?? null, 'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], array_map(fn ($l) => [
                'description' => $l['description'], 'code' => $l['code'] ?? null, 'quantity' => $sign * abs((float) $l['quantity']),
                'unit_price' => (float) $l['unit_price'], 'tax_rate' => (float) $l['tax_rate'], 'discount' => (float) ($l['discount'] ?? 0),
                'additional_discount' => (float) ($l['additional_discount'] ?? 0),
                // Стоката се враќа во магацин само со книжно одобрение за поврат
                'article_id' => $type === 'credit_note' ? ($l['article_id'] ?? null) : null,
                'bundle_id' => $type === 'credit_note' ? ($l['bundle_id'] ?? null) : null,
            ], $lines));

            if ($type === 'credit_note' && $original) {
                $this->offset($user, $original, $note);
            }

            return $note;
        });
    }

    /** Авансна фактура: примен аванс со ДДВ (бруто) по стапка — основата се пресметува од бруто износот */
    public function advance(User $user, array $data): Invoice
    {
        $rate = (float) $data['tax_rate'];
        $gross = (float) $data['amount'];

        return DB::transaction(fn () => $this->createDocument($user, 'advance', null, $data['issue_date'], [
            'client_id' => $data['client_id'], 'currency' => $data['currency'], 'cost_center_id' => $data['cost_center_id'] ?? null,
            'due_date' => $data['issue_date'], 'notes' => $data['notes'] ?? null,
        ], [[
            'description' => $data['description'], 'quantity' => 1, 'unit_price' => round($gross / (1 + $rate / 100), 2),
            'tax_rate' => $rate, 'discount' => 0, 'additional_discount' => 0,
        ]]));
    }

    /**
     * Одбиј ги авансите во конечната фактура: секој аванс до неговиот неискористен дел, вкупно до
     * износот на фактурата. Делот од авансот станува „платено“ на конечната фактура.
     */
    public function applyAdvances(User $user, Invoice $invoice, array $advanceIds): void
    {
        $this->clearAdvances($invoice);
        $invoice->refresh();
        $left = (float) $invoice->total;

        foreach (Invoice::where('user_id', $user->id)->whereIn('id', $advanceIds)->where('document_type', 'advance')
            ->where('client_id', $invoice->client_id)->where('currency', $invoice->currency)->whereNotIn('status', ['cancelled', 'draft'])
            ->with('items')->orderBy('issue_date')->get() as $adv) {
            $free = $this->advanceFree($adv, $invoice->id);
            $amount = round(min($free, $left), 2);
            if ($amount < 0.01) {
                continue;
            }
            $share = (float) $adv->total > 0 ? $amount / (float) $adv->total : 0;
            $tax = round((float) $adv->tax_amount * $share, 2);
            InvoiceAdvance::create(['invoice_id' => $invoice->id, 'advance_invoice_id' => $adv->id, 'amount' => $amount, 'base' => round($amount - $tax, 2), 'tax' => $tax]);
            $this->payments->allocate($user->id, $invoice, $amount, $invoice->issue_date, $adv, 'advance', 'Аванс ' . $adv->invoice_number);
            $left -= $amount;
        }
    }

    public function clearAdvances(Invoice $invoice): void
    {
        PaymentAllocation::where('document_type', 'invoice')->where('document_id', $invoice->id)->where('kind', 'advance')->delete();
        InvoiceAdvance::where('invoice_id', $invoice->id)->delete();
        $this->payments->refresh($invoice);
    }

    /** Неискористен дел од авансна фактура (без одбивањето во $exceptInvoiceId) */
    public function advanceFree(Invoice $advance, ?int $exceptInvoiceId = null): float
    {
        $used = InvoiceAdvance::where('advance_invoice_id', $advance->id)->when($exceptInvoiceId, fn ($q) => $q->where('invoice_id', '!=', $exceptInvoiceId))->sum('amount');

        return round((float) $advance->total - (float) $used, 2);
    }

    /** Авансни фактури на купувачот што уште не се целосно одбиени */
    public function openAdvances(User $user, ?int $clientId = null, ?int $exceptInvoiceId = null): array
    {
        return Invoice::where('user_id', $user->id)->where('document_type', 'advance')->whereNotIn('status', ['cancelled', 'draft'])
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->whereDoesntHave('relatedDocuments', fn ($q) => $q->where('document_type', 'storno'))
            ->orderBy('issue_date')->get(['id', 'client_id', 'invoice_number', 'issue_date', 'total', 'tax_amount', 'currency'])
            ->map(fn (Invoice $a) => ['id' => $a->id, 'client_id' => $a->client_id, 'number' => $a->invoice_number, 'date' => $a->issue_date->toDateString(),
                'currency' => $a->currency, 'total' => (float) $a->total, 'free' => $this->advanceFree($a, $exceptInvoiceId)])
            ->filter(fn ($a) => $a['free'] >= 0.01)->values()->all();
    }

    // ---------------------------------------------------------------- stock

    /** Излез на стока по ставките (негативна количина = враќање во магацин) */
    public function deductStock(Invoice $invoice): void
    {
        if ($invoice->document_type === 'advance' || $invoice->document_type === 'debit_note') {
            return;
        }
        foreach ($invoice->items as $item) {
            if ($item->article_id && ($article = Article::find($item->article_id)) && $article->track_inventory) {
                $article->deductStock($item->quantity, 'invoice', $invoice->id);
            }
            if ($item->bundle_id && ($bundle = Bundle::with('bundleItems.article')->find($item->bundle_id))) {
                $bundle->deductComponentStocks($item->quantity, 'invoice', $invoice->id);
            }
        }
    }

    public function restoreStock(Invoice $invoice): void
    {
        if ($invoice->document_type === 'advance' || $invoice->document_type === 'debit_note') {
            return;
        }
        foreach ($invoice->items as $item) {
            if ($item->article_id && ($article = Article::find($item->article_id)) && $article->track_inventory) {
                $article->addStock($item->quantity, "Restored: invoice #{$invoice->invoice_number}", 'adjustment', 'invoice_restore', $invoice->id);
            }
            if ($item->bundle_id && ($bundle = Bundle::with('bundleItems.article')->find($item->bundle_id))) {
                $bundle->restoreComponentStocks($item->quantity, 'invoice_restore', $invoice->id);
            }
        }
    }

    // ---------------------------------------------------------------- helpers

    private function createDocument(User $user, string $type, ?Invoice $original, string $date, array $attrs, array $lines): Invoice
    {
        $year = Carbon::parse($date)->year;
        $sequence = Invoice::getNextSequence($user->id, $year);
        $prefix = Invoice::DOCUMENT_PREFIX[$type] ?? null;

        $doc = $user->invoices()->create($attrs + [
            'invoice_number' => Invoice::formatInvoiceNumber($prefix, $year, $sequence),
            'invoice_prefix' => $prefix,
            'invoice_sequence' => $sequence,
            'invoice_year' => $year,
            'document_type' => $type,
            'related_invoice_id' => $original?->id,
            'issue_date' => $date,
            'due_date' => $attrs['due_date'] ?? $date,
            'status' => 'sent',
            'tax_rate' => 0,
            'subtotal' => 0,
            'tax_amount' => 0,
            'total' => 0,
        ]);
        foreach ($lines as $l) {
            $doc->items()->create($l);
        }
        $doc->load('items');
        $this->deductStock($doc);
        $doc->calculateTotals();

        return $doc->fresh(['items']);
    }

    /**
     * Пребивање на негативен документ со отвореното салдо на основната фактура: основната се
     * намалува, негативниот документ се затвора. Ако основната е веќе платена, негативниот
     * документ останува отворен (за враќање пари на купувачот).
     */
    private function offset(User $user, Invoice $original, Invoice $negative): void
    {
        $amount = round(min($this->payments->openAmount($original), abs((float) $negative->total)), 2);
        if ($amount < 0.01) {
            return;
        }
        $this->payments->allocate($user->id, $original, $amount, $negative->issue_date, $negative, 'credit', $negative->invoice_number);
        $this->payments->allocate($user->id, $negative, -$amount, $negative->issue_date, $original, 'credit', $original->invoice_number);
    }
}
