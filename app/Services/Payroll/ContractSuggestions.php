<?php

namespace App\Services\Payroll;

use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Client;
use App\Models\IncomeType;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Предлог за договори на дело од извод.
 *
 * Исплатите по е-ПДД во изводот имаат ист 22-цифрен број во целта (повикувањето од УЈП):
 * нето до секое физичко лице + данок до Трезор. Од нив се предлагаат нацрт-договори: лице
 * (постоечки партнер по сметка или назив, или нов), нето износ, датум и вид приход — видот се
 * погодува така што данокот пресметан од нетото се совпаѓа со една од уплатите до Трезор.
 * ЕМБГ, описот и проверката на видот ги дополнува корисникот.
 */
class ContractSuggestions
{
    /** Сметки на буџетот на РСМ (Трезор) — тука оди данокот по е-ПДД */
    private const TREASURY_PREFIX = '100000000063';

    /** @return array<int, array{folio: string, date: string, people: array, tax_bank: float, tax_suggested: float}> */
    public function forStatement(User $user, BankStatement $statement): array
    {
        // Ставки што уште не се поврзани со ништо (ако е-ПДД веќе постои, тие се поврзани со неа)
        $txs = $statement->transactions()->where('type', 'expense')->where('match_status', '!=', 'ignored')
            ->whereDoesntHave('allocations')->orderBy('id')->get();

        $groups = [];
        foreach ($txs as $tx) {
            $folio = $this->folio($tx);
            if ($folio) {
                $groups[$folio][] = $tx;
            }
        }

        $clients = $user->clients()->get(['id', 'name', 'company', 'bank_account', 'embg', 'kind']);
        $out = [];
        foreach ($groups as $folio => $lines) {
            $taxLines = collect($lines)->filter(fn ($t) => $this->isTreasury($t));
            $people = collect($lines)->reject(fn ($t) => $this->isTreasury($t))->values();
            if ($people->isEmpty()) {
                continue;
            }
            // id на уплатата до Трезор => износ; секое лице „троши“ една уплата чијшто износ одговара
            $taxLeft = $taxLines->mapWithKeys(fn ($t) => [$t->id => (float) $t->amount])->all();

            // Договори веќе креирани од овој извод (описот го содржи бројот на е-ПДД)
            $existing = \App\Models\ServiceContract::where('user_id', $user->id)->where('description', 'like', "%{$folio}%")
                ->get(['id', 'client_id', 'net', 'pdd_calculation_id']);

            $rows = [];
            foreach ($people as $t) {
                [$type, $calc, $matched, $taxTxId, $norm] = $this->guessType((float) $t->amount, $t->date->toDateString(), $taxLeft);
                $client = $this->findPerson($clients, $t);
                $contract = $client ? $existing->first(fn ($c) => $c->client_id === $client->id && abs((float) $c->net - (float) $t->amount) <= 0.5) : null;
                $rows[] = [
                    'transaction_id' => $t->id,
                    'date' => $t->date->toDateString(),
                    'name' => $t->counterparty_name ?: ($client?->name ?? '—'),
                    'account' => $t->counterparty_account,
                    'client_id' => $client?->id,
                    'has_embg' => (bool) $client?->embg,
                    'net' => (float) $t->amount,
                    'income_type_code' => $type?->code,
                    'income_type_name' => $type?->name,
                    'gross' => $calc['gross'] ?? null,
                    'tax' => $calc['tax'] ?? null,
                    'tax_matches_bank' => $matched,
                    // Уплатата до Трезор што е данокот за ова лице (и кога видот не е во шифрарникот)
                    'tax_transaction_id' => $taxTxId,
                    'tax_paid' => $taxTxId ? (float) $taxLines->firstWhere('id', $taxTxId)->amount : null,
                    // Нормирани трошоци % изведени од платениот данок кога ниту еден вид приход не одговара
                    'inferred_normalized_costs' => $norm,
                    'contract_id' => $contract?->id,
                ];
            }

            $out[] = [
                'folio' => $folio,
                'date' => $people->first()->date->toDateString(),
                'people' => $rows,
                'tax_bank' => round($taxLines->sum(fn ($t) => (float) $t->amount), 2),
                'tax_suggested' => round(collect($rows)->sum('tax'), 2),
            ];
        }

        return $out;
    }

    /** 22-цифрениот број на е-ПДД во целта или повикувањето */
    public function folio(BankTransaction $tx): ?string
    {
        $text = implode(' ', array_filter([$tx->description, $tx->payment_reference, $tx->reference]));

        return preg_match('/(?<!\d)(\d{22})(?!\d)/', $text, $m) ? $m[1] : null;
    }

    public function isTreasury(BankTransaction $tx): bool
    {
        $account = preg_replace('/\D/', '', (string) $tx->counterparty_account);

        return str_starts_with($account, self::TREASURY_PREFIX)
            || str_contains(mb_strtolower((string) $tx->counterparty_name), 'трезор');
    }

    /**
     * Вид приход чијшто данок (пресметан од нетото) е еден од износите до Трезор; ја „троши“ таа уплата.
     *
     * Ако ниту еден вид од шифрарникот не одговара, се проверуваат вообичаените нормирани трошоци
     * (10% данок): така се знае дека данокот е платен и колкави се трошоците, иако видот го нема.
     *
     * @param array<int, float> $taxLeft  id на уплатата => износ
     * @return array{0: ?IncomeType, 1: ?array, 2: bool, 3: ?int, 4: ?float}
     */
    private function guessType(float $net, string $date, array &$taxLeft): array
    {
        $types = IncomeType::where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderBy('code')->get();
        foreach ($types as $type) {
            $calc = PersonalIncomeTax::calculate($type, $net, 'net');
            foreach ($taxLeft as $id => $paid) {
                if (abs($paid - $calc['tax']) <= 1) {
                    unset($taxLeft[$id]);

                    return [$type, $calc, true, $id, null];
                }
            }
        }
        $default = $types->firstWhere('code', 'S1.16') ?? $types->first();
        $defaultCalc = $default ? PersonalIncomeTax::calculate($default, $net, 'net') : null;

        foreach ([10, 15, 20, 25, 30, 40, 50] as $norm) {
            if ($types->contains(fn ($t) => (float) $t->normalized_costs === (float) $norm && (float) $t->tax_rate === 10.0)) {
                continue; // веќе проверено погоре
            }
            $calc = PersonalIncomeTax::calculate(new IncomeType(['tax_rate' => 10, 'normalized_costs' => $norm]), $net, 'net');
            foreach ($taxLeft as $id => $paid) {
                if (abs($paid - $calc['tax']) <= 1) {
                    unset($taxLeft[$id]);

                    return [$default, $defaultCalc, false, $id, (float) $norm];
                }
            }
        }

        return [$default, $defaultCalc, false, null, null];
    }

    /** Постоечко физичко лице по сметка, па по назив */
    private function findPerson(Collection $clients, BankTransaction $tx): ?Client
    {
        $acc = preg_replace('/\D/', '', (string) $tx->counterparty_account);
        if ($acc !== '') {
            $hit = $clients->first(fn ($c) => $c->bank_account && str_ends_with(preg_replace('/\D/', '', $c->bank_account), $acc));
            if ($hit) {
                return $hit;
            }
        }
        $name = mb_strtolower(trim((string) $tx->counterparty_name));

        return $name === '' ? null : $clients->first(fn ($c) => mb_strtolower(trim((string) $c->name)) === $name || mb_strtolower(trim((string) $c->company)) === $name);
    }
}
