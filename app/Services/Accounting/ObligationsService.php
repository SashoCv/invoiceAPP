<?php

namespace App\Services\Accounting;

use App\Models\User;
use Carbon\Carbon;

/**
 * Обврски овој месец — what the company has to file or pay and by when, so the work
 * comes to the user on the dashboard instead of them searching the menu.
 * Each module adds its own items (ДДВ, е-ПДД, МПИН, извод…).
 */
class ObligationsService
{
    public function __construct(private VatService $vat)
    {
    }

    /** @return array<int, array{key: string, title: string, detail: ?string, due: ?string, days_left: ?int, url: string, level: string}> */
    public function for(User $user, ?Carbon $today = null): array
    {
        $today ??= now();
        $agency = $user->agency;
        $items = [];

        // ДДВ: обврзник → ДДВ-04 до 25-ти; не-обврзник → праг за регистрација
        if ($agency && $agency->vat_status === 'payer') {
            $r = VatService::nextReturn($agency, $today);
            $filed = \App\Models\VatReturn::where('user_id', $user->id)->where('period_from', $r['from'])->where('status', 'submitted')->exists();
            if (!$filed) $items[] = $this->item('vat_return', __('vat.next_return', ['period' => $r['label']]), __('vat.return_hint'), $r['due'], $r['days_left'], $user->hasAccounting() ? '/accounting/vat' : '/settings/tax');
        } elseif ($agency) {
            $t = $this->vat->threshold($user, $today);
            if ($t['crossed']) {
                $items[] = $this->item('vat_registration', __('vat.deadline', ['date' => Carbon::parse($t['crossed']['deadline'])->format('d.m.Y')]),
                    __('vat.liable_from', ['date' => Carbon::parse($t['crossed']['liable_from'])->format('d.m.Y')]), $t['crossed']['deadline'], $t['crossed']['days_left'], '/settings/tax', 'danger');
            } elseif ($t['level'] !== 'ok') {
                $items[] = $this->item('vat_threshold', __('vat.meter_title') . ': ' . $t['percent'] . '%', __('vat.meter_warning'), null, null, '/settings/tax', 'warning');
            }
        }

        // Изводи: уплати за потврда / неповрзани
        $toMatch = \App\Models\BankTransaction::where('user_id', $user->id)->whereNotNull('bank_statement_id')
            ->whereIn('match_status', ['suggested', 'unmatched'])->where('date', '>=', $today->copy()->subMonths(3))->count();
        if ($toMatch > 0) {
            $items[] = $this->item('bank_match', __('books.obligation_bank', ['count' => $toMatch]), null, null, null, '/bank-statements', 'warning');
        }

        // Изводи: ставки на кои им недостасува документ (фискална сметка, фактура, е-ПДД)
        $missing = \App\Models\BankTransaction::where('user_id', $user->id)->whereNotNull('bank_statement_id')
            ->where('date', '>=', $today->copy()->subMonths(3))->where('match_status', '!=', 'ignored')->whereNull('document_path')
            ->with('allocations:id,source_type,source_id,amount')->get()
            ->filter(fn ($t) => ($c = \App\Services\Bank\DocumentCheck::for($t, (float) $t->allocations->sum('amount'))) && $c['level'] === 'warning')
            ->count();
        if ($missing > 0) {
            $items[] = $this->item('bank_documents', __('bank.obligation_documents', ['count' => $missing]), __('bank.obligation_documents_hint'), null, null, '/bank-statements', 'warning');
        }

        // МПИН: пресметка на плата што не е поднесена (рок 10-ти во наредниот месец)
        foreach (\App\Models\PayrollRun::where('user_id', $user->id)->where('status', 'draft')->get() as $r) {
            $due = Carbon::createFromFormat('Y-m', $r->period)->startOfMonth()->addMonth()->day(10);
            $items[] = $this->item("mpin_{$r->id}", __('payroll.obligation_mpin', ['period' => $r->period]), null, $due->toDateString(),
                (int) $today->copy()->startOfDay()->diffInDays($due, false), "/accounting/payroll/runs/{$r->id}");
        }

        // е-ПДД: прифатени а неплатени пресметки, и пресметки без рекапитулација од УЈП
        if ($user->hasAccounting()) {
            foreach (\App\Models\PddCalculation::where('user_id', $user->id)->whereIn('status', ['draft', 'submitted', 'accepted'])->get() as $c) {
                $due = $c->payment_date->toDateString();
                $items[] = $c->status === 'accepted'
                    ? $this->item("pdd_pay_{$c->id}", __('payroll.obligation_pay', ['number' => $c->number, 'amount' => number_format($c->ujp_gross ?? $c->gross, 0, ',', '.')]),
                        $c->folio_number ? __('payroll.folio') . ': ' . $c->folio_number : null, $due, (int) $today->copy()->startOfDay()->diffInDays($c->payment_date, false), "/accounting/payroll/calculations/{$c->id}")
                    : $this->item("pdd_recap_{$c->id}", __('payroll.obligation_recap', ['number' => $c->number]), null, $due,
                        (int) $today->copy()->startOfDay()->diffInDays($c->payment_date, false), "/accounting/payroll/calculations/{$c->id}");
            }
        }

        usort($items, fn ($a, $b) => [$a['due'] === null, $a['due']] <=> [$b['due'] === null, $b['due']]);

        return $items;
    }

    public function item(string $key, string $title, ?string $detail, ?string $due, ?int $daysLeft, string $url, ?string $level = null): array
    {
        $level ??= $daysLeft === null ? 'info' : ($daysLeft < 0 ? 'danger' : ($daysLeft <= 5 ? 'warning' : 'info'));

        return ['key' => $key, 'title' => $title, 'detail' => $detail, 'due' => $due, 'days_left' => $daysLeft, 'url' => $url, 'level' => $level];
    }
}
