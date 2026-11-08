<?php

namespace App\Services\Accounting;

use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\PddCalculation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Плаќања: распределба на уплата / исплата на документи (делумно, повеќе фактури со една
 * уплата, аванс, компензација), салдо и статус на документот, отворени ставки и ИОС.
 * The paid amount of a document is always the sum of its allocations.
 */
class PaymentService
{
    public const TOLERANCE = 0.5;

    public function allocate(int $userId, Model $document, float $amount, $date, ?Model $source = null, string $kind = 'payment', ?string $note = null): PaymentAllocation
    {
        $allocation = PaymentAllocation::create([
            'user_id' => $userId,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'document_type' => $document->getMorphClass(),
            'document_id' => $document->getKey(),
            'amount' => round($amount, 2),
            'date' => Carbon::parse($date)->toDateString(),
            'kind' => $kind,
            'note' => $note,
        ]);
        $this->refresh($document);

        return $allocation;
    }

    public function remove(PaymentAllocation $allocation): void
    {
        $document = $allocation->document;
        $allocation->delete();
        if ($document) {
            $this->refresh($document);
        }
    }

    /** Remove every allocation made from a bank transaction / cash entry (e.g. when it is deleted) */
    public function removeForSource(Model $source): void
    {
        foreach (PaymentAllocation::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->get() as $a) {
            $this->remove($a);
        }
    }

    /** Recompute paid amount and status of a document from its allocations */
    public function refresh(Model $document): void
    {
        $paid = (float) PaymentAllocation::where('document_type', $document->getMorphClass())->where('document_id', $document->getKey())->sum('amount');
        $lastDate = PaymentAllocation::where('document_type', $document->getMorphClass())->where('document_id', $document->getKey())->max('date');

        if ($document instanceof Invoice) {
            // Книжно одобрение / сторно имаат негативен износ: „платено“ кога е целосно пребиено или вратено
            $total = (float) $document->total;
            $full = $total < 0 ? $paid <= $total + self::TOLERANCE : $paid >= $total - self::TOLERANCE;
            $status = $document->status;
            if ($status !== 'cancelled') {
                // invoices.status has no „unpaid“: an invoice that is no longer fully paid is sent / overdue again
                $notPaid = $document->due_date && $document->due_date->isPast() ? 'overdue' : 'sent';
                $status = $full && abs($paid) > 0 ? 'paid' : ($status === 'paid' ? $notPaid : $status);
            }
            $document->forceFill(['paid_amount' => $paid, 'status' => $status, 'paid_date' => $status === 'paid' ? $lastDate : null])->saveQuietly();
        } elseif ($document instanceof IncomingInvoice) {
            $amount = (float) $document->amount;
            $full = ($amount < 0 ? $paid <= $amount + self::TOLERANCE : $paid >= $amount - self::TOLERANCE) && abs($paid) > 0;
            $document->forceFill(['paid_amount' => $paid, 'status' => $full ? 'paid' : 'unpaid', 'paid_date' => $full ? $lastDate : null])->saveQuietly();
        } elseif ($document instanceof PddCalculation) {
            $full = $paid >= (float) ($document->ujp_gross ?? $document->gross) - self::TOLERANCE;
            if ($full && $paid > 0) {
                $document->forceFill(['status' => 'paid', 'paid_at' => $lastDate])->saveQuietly();
            } elseif ($document->status === 'paid') {
                $document->forceFill(['status' => $document->ujp_number ? 'accepted' : 'draft', 'paid_at' => null])->saveQuietly();
            }
        }
    }

    /** Mark a document fully paid / unpaid by hand (keeps the old status toggles working) */
    public function setPaidManually(int $userId, Model $document, bool $paid, $date = null): void
    {
        if ($paid) {
            $open = $this->openAmount($document);
            if ($open > self::TOLERANCE) {
                $this->allocate($userId, $document, $open, $date ?? now(), null, 'manual');
            }
            return;
        }
        PaymentAllocation::where('document_type', $document->getMorphClass())->where('document_id', $document->getKey())
            ->where('kind', 'manual')->delete();
        $this->refresh($document);
    }

    public function openAmount(Model $document): float
    {
        $total = match (true) {
            $document instanceof Invoice => (float) $document->total,
            $document instanceof IncomingInvoice => (float) $document->amount,
            $document instanceof PddCalculation => (float) ($document->ujp_gross ?? $document->gross),
            default => 0.0,
        };
        $paid = (float) PaymentAllocation::where('document_type', $document->getMorphClass())->where('document_id', $document->getKey())->sum('amount');

        return round($total - $paid, 2);
    }

    /**
     * Отворени ставки на датум: побарувања од купувачи (излезни фактури) или обврски кон
     * добавувачи (влезни фактури), со доцнење по доспевање.
     *
     * @return Collection<int, array>
     */
    public function openItems(User $user, string $side, ?string $asOf = null, ?int $partnerId = null): Collection
    {
        $asOf ??= now()->toDateString();
        $paidByDoc = PaymentAllocation::where('user_id', $user->id)->where('document_type', $side === 'customers' ? 'invoice' : 'incoming_invoice')
            ->where('date', '<=', $asOf)->groupBy('document_id')->selectRaw('document_id, SUM(amount) as paid')->pluck('paid', 'document_id');

        if ($side === 'customers') {
            $docs = $user->invoices()->with('client:id,name,company')->whereNotIn('status', ['cancelled', 'draft'])->where('issue_date', '<=', $asOf)
                ->when($partnerId, fn ($q) => $q->where('client_id', $partnerId))
                ->get(['id', 'client_id', 'invoice_number', 'issue_date', 'due_date', 'total', 'currency'])
                ->map(fn ($i) => [
                    'id' => $i->id, 'type' => 'invoice', 'number' => $i->invoice_number, 'date' => $i->issue_date->toDateString(),
                    'due_date' => $i->due_date?->toDateString(), 'total' => (float) $i->total, 'currency' => $i->currency,
                    'partner_id' => $i->client_id, 'partner' => $i->client?->company ?: $i->client?->name, 'url' => "/invoices/{$i->id}",
                ]);
        } else {
            $docs = IncomingInvoice::where('user_id', $user->id)->with('client:id,name,company')->where('date', '<=', $asOf)
                ->when($partnerId, fn ($q) => $q->where('client_id', $partnerId))
                ->get(['id', 'client_id', 'supplier_name', 'invoice_number', 'date', 'due_date', 'amount', 'currency'])
                ->map(fn ($i) => [
                    'id' => $i->id, 'type' => 'incoming_invoice', 'number' => $i->invoice_number ?: '—', 'date' => $i->date->toDateString(),
                    'due_date' => $i->due_date?->toDateString(), 'total' => (float) $i->amount, 'currency' => $i->currency,
                    'partner_id' => $i->client_id, 'partner' => $i->client?->company ?: $i->client?->name ?: $i->supplier_name, 'url' => '/expenses?tab=incoming',
                ]);
        }

        $asOfDate = Carbon::parse($asOf);

        return $docs->map(function ($d) use ($paidByDoc, $asOfDate) {
            $d['paid'] = round((float) ($paidByDoc[$d['id']] ?? 0), 2);
            $d['open'] = round($d['total'] - $d['paid'], 2);
            $d['days_overdue'] = $d['due_date'] ? max(0, (int) Carbon::parse($d['due_date'])->diffInDays($asOfDate, false)) : 0;
            $d['bucket'] = match (true) {
                $d['days_overdue'] === 0 => 'current',
                $d['days_overdue'] <= 30 => '1_30',
                $d['days_overdue'] <= 60 => '31_60',
                $d['days_overdue'] <= 90 => '61_90',
                default => '90_plus',
            };

            return $d;
        })->filter(fn ($d) => abs($d['open']) > self::TOLERANCE)->sortBy([['partner', 'asc'], ['date', 'asc']])->values();
    }

    /** Open documents of a partner, oldest first — for allocating an incoming / outgoing payment */
    public function openForPartner(User $user, string $side, ?int $partnerId): Collection
    {
        return $partnerId ? $this->openItems($user, $side, null, $partnerId)->sortBy('date')->values() : collect();
    }
}
