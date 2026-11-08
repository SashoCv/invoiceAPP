<?php

namespace App\Services\Payroll;

use App\Models\BankStatement;
use App\Models\PddCalculation;
use App\Models\ServiceContract;
use App\Models\User;
use App\Services\Bank\TransactionMatcher;
use Illuminate\Support\Facades\DB;

/**
 * е-ПДД пресметка од извод — без рачен внес.
 *
 * Кога во изводот има исплата по е-ПДД, пресметката е веќе поднесена и прифатена во УЈП
 * (22-цифрениот број на е-ПДД е во целта на налогот) и платена. Ако за секое лице од тој број
 * постои договор на дело, програмата сама ја прави пресметката: ги групира договорите, го
 * запишува бројот на е-ПДД и износите што се платени (нето до лицата + данок до Трезор) како
 * износи од УЈП, па ги поврзува ставките од изводот. Ако нашата пресметка по договорите се
 * разликува од платеното (на пр. погрешен вид приход), пресметката го покажува тоа.
 */
class StatementPdd
{
    public function __construct(private ContractSuggestions $suggestions, private TransactionMatcher $matcher)
    {
    }

    /** @return int  колку пресметки се креирани */
    public function run(User $user, BankStatement $statement): int
    {
        $txs = $statement->transactions()->where('type', 'expense')->where('match_status', '!=', 'ignored')
            ->whereDoesntHave('allocations')->orderBy('id')->get();

        $groups = [];
        foreach ($txs as $tx) {
            if ($folio = $this->suggestions->folio($tx)) {
                $groups[$folio][] = $tx;
            }
        }

        $made = 0;
        foreach ($groups as $folio => $lines) {
            if (PddCalculation::where('user_id', $user->id)->where('folio_number', $folio)->exists()) {
                continue; // пресметката веќе постои — изводот само се поврзува
            }
            $people = collect($lines)->reject(fn ($t) => $this->suggestions->isTreasury($t));
            $tax = collect($lines)->filter(fn ($t) => $this->suggestions->isTreasury($t))->sum(fn ($t) => (float) $t->amount);
            $contracts = ServiceContract::where('user_id', $user->id)->whereNull('pdd_calculation_id')
                ->where('description', 'like', "%{$folio}%")->get();
            // Само кога секое исплатено лице има договор — инаку пресметката би била нецелосна
            if ($people->isEmpty() || $contracts->count() < $people->count()) {
                continue;
            }

            // Договорите да се точно како платеното (нето + данокот на лицето од истиот извод)
            $paid = collect($this->suggestions->forStatement($user, $statement))->firstWhere('folio', $folio)['people'] ?? [];
            foreach ($paid as $p) {
                $c = $contracts->firstWhere('id', $p['contract_id']);
                if ($c && $p['tax_paid'] && abs((float) $c->tax - $p['tax_paid']) > 1) {
                    $type = \App\Models\IncomeType::where('code', $c->income_type_code)->orderByDesc('valid_from')->first();
                    if ($type) {
                        $c->update(PersonalIncomeTax::fromPaid($type, (float) $p['net'], (float) $p['tax_paid']));
                    }
                }
            }

            DB::transaction(function () use ($user, $statement, $folio, $people, $tax, $contracts) {
                $date = $people->first()->date;
                $net = round($people->sum(fn ($t) => (float) $t->amount), 2);
                $calc = PddCalculation::create([
                    'user_id' => $user->id,
                    'number' => 'ПДД-' . (PddCalculation::where('user_id', $user->id)->whereYear('payment_date', $date->year)->count() + 1) . '/' . $date->year,
                    'payment_date' => $date->toDateString(),
                    'status' => 'accepted',
                    'folio_number' => $folio,
                    'ujp_net' => $net,
                    'ujp_tax' => round($tax, 2),
                    'ujp_gross' => round($net + $tax, 2),
                    'notes' => __('payroll.from_statement_calc_note', ['number' => $statement->number ?? '—', 'date' => $date->format('d.m.Y')]),
                ]);
                ServiceContract::whereIn('id', $contracts->pluck('id'))->update(['pdd_calculation_id' => $calc->id]);
                $calc->refreshTotals();
            });
            $made++;
        }

        if ($made) {
            // Ставките (нето до лицата и данокот) се поврзуваат со пресметката по бројот на е-ПДД
            foreach ($statement->transactions()->whereIn('match_status', ['unmatched', 'suggested'])->get() as $tx) {
                $tx->match_status = 'unmatched';
                $this->matcher->match($tx);
            }
        }

        return $made;
    }
}
