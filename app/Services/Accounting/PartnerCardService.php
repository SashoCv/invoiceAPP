<?php

namespace App\Services\Accounting;

use App\Models\Client;
use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Аналитичка картица на партнер: хронолошки сите задолжувања (фактури, книжни задолженија)
 * и раздолжувања (уплати, одобренија, сторна, пребивање со аванс) со салдо по секој ред,
 * почетно салдо пред периодот и отворени документи. Посебно по валута, бидејќи уплатите
 * се распределени во валутата на документот.
 *
 * Купувач: должи = задолжено − платено. Добавувач: должиме = фактурирано − исплатено.
 * Пребивањето книжно одобрение ↔ фактура (kind 'credit') е нула во збир, па не се прикажува.
 */
class PartnerCardService
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function build(User $user, Client $client, string $side, string $from, string $to): array
    {
        $docs = $side === 'suppliers' ? $this->supplierDocs($user, $client, $to) : $this->customerDocs($user, $client, $to);
        $allocs = $this->allocations($user, $side, $docs->pluck('id')->all(), $to);
        $docsById = $docs->keyBy('id');

        $rows = $docs->map(fn ($d) => [
            'date' => $d['date'], 'kind' => 'document', 'type' => $d['type'], 'number' => $d['number'], 'url' => $d['url'],
            'description' => $d['label'], 'due_date' => $d['due_date'], 'currency' => $d['currency'],
            'charge' => max(0, $d['total']), 'payment' => max(0, -$d['total']), 'sort' => 0,
        ])->concat($allocs->map(function ($a) use ($docsById) {
            $doc = $docsById[$a->document_id];

            return [
                'date' => $a->date->toDateString(), 'kind' => 'payment', 'type' => $a->kind, 'number' => $doc['number'], 'url' => $doc['url'],
                'description' => $this->paymentLabel($a), 'due_date' => null, 'currency' => $doc['currency'],
                'charge' => max(0, -$a->amount), 'payment' => max(0, $a->amount), 'sort' => 1,
            ];
        }));

        $currencies = $rows->groupBy('currency')->map(function (Collection $list, string $currency) use ($from) {
            $sorted = $list->sortBy([['date', 'asc'], ['sort', 'asc'], ['number', 'asc']])->values();
            $before = $sorted->filter(fn ($r) => $r['date'] < $from);
            $opening = round($before->sum('charge') - $before->sum('payment'), 2);
            $balance = $opening;
            $period = $sorted->filter(fn ($r) => $r['date'] >= $from)->values()->map(function ($r) use (&$balance) {
                $balance = round($balance + $r['charge'] - $r['payment'], 2);
                unset($r['sort']);

                return $r + ['balance' => $balance];
            });

            return [
                'currency' => $currency,
                'opening' => $opening,
                'charge' => round($period->sum('charge'), 2),
                'payment' => round($period->sum('payment'), 2),
                'closing' => $balance,
                'rows' => $period->all(),
            ];
        })->sortByDesc(fn ($c) => $c['currency'] === 'MKD')->values();

        $asOf = min($to, now()->toDateString());
        $open = $this->payments->openItems($user, $side, $asOf, $client->id)
            ->filter(fn ($d) => isset($docsById[$d['id']]))
            ->map(fn ($d) => $d + ['label' => $docsById[$d['id']]['label'] ?? null])->values();

        return [
            'side' => $side,
            'from' => $from,
            'to' => $to,
            'currencies' => $currencies->all(),
            'as_of' => $asOf,
            'open' => $open->all(),
            'overdue' => round($open->where('days_overdue', '>', 0)->sum('open'), 2),
        ];
    }

    /** Дали партнерот има документи на страната (за да се прикаже изборот купувач / добавувач) */
    public function sides(User $user, Client $client): array
    {
        return [
            'customers' => Invoice::where('user_id', $user->id)->where('client_id', $client->id)->exists(),
            'suppliers' => IncomingInvoice::where('user_id', $user->id)->where('client_id', $client->id)->exists(),
        ];
    }

    private function customerDocs(User $user, Client $client, string $to): Collection
    {
        return Invoice::where('user_id', $user->id)->where('client_id', $client->id)
            ->whereNotIn('status', ['cancelled', 'draft'])->where('issue_date', '<=', $to)
            ->get(['id', 'invoice_number', 'issue_date', 'due_date', 'total', 'currency', 'document_type'])
            ->map(fn (Invoice $i) => [
                'id' => $i->id, 'type' => $i->document_type ?: 'invoice', 'number' => $i->invoice_number, 'url' => "/invoices/{$i->id}",
                'label' => $i->documentLabel(), 'date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date?->toDateString(),
                'total' => (float) $i->total, 'currency' => $i->currency ?: 'MKD',
            ]);
    }

    private function supplierDocs(User $user, Client $client, string $to): Collection
    {
        return IncomingInvoice::where('user_id', $user->id)->where('client_id', $client->id)->where('date', '<=', $to)
            ->get(['id', 'invoice_number', 'date', 'due_date', 'amount', 'currency', 'document_type'])
            ->map(fn (IncomingInvoice $i) => [
                'id' => $i->id, 'type' => $i->document_type ?: 'invoice', 'number' => $i->invoice_number ?: '—', 'url' => '/expenses?tab=incoming',
                'label' => match ($i->document_type) {
                    'credit_note' => 'Книжно одобрение (влезно)',
                    'debit_note' => 'Книжно задолжение (влезно)',
                    default => 'Влезна фактура',
                },
                'date' => $i->date->toDateString(), 'due_date' => $i->due_date?->toDateString(),
                'total' => (float) $i->amount, 'currency' => $i->currency ?: 'MKD',
            ]);
    }

    private function allocations(User $user, string $side, array $ids, string $to): Collection
    {
        if (!$ids) {
            return collect();
        }

        return PaymentAllocation::where('user_id', $user->id)
            ->where('document_type', $side === 'suppliers' ? 'incoming_invoice' : 'invoice')
            ->whereIn('document_id', $ids)->where('kind', '!=', 'credit')->where('date', '<=', $to)
            ->with('source')->get();
    }

    private function paymentLabel(PaymentAllocation $a): string
    {
        if ($a->kind === 'advance') {
            return 'Пребивање со ' . mb_strtolower($a->note ?: 'аванс');
        }
        if ($a->kind === 'manual') {
            return 'Означено како платено';
        }

        return match ($a->source_type) {
            'bank_transaction' => 'Банка' . ($a->source?->statement?->number ? ' — извод ' . $a->source->statement->number : ''),
            'cash_entry' => 'Благајна' . ($a->source?->number ? ' — ' . $a->source->number : ''),
            default => $a->note ?: 'Плаќање',
        };
    }

    public static function defaultFrom(?string $to = null): string
    {
        return Carbon::parse($to ?? now())->startOfYear()->toDateString();
    }
}
