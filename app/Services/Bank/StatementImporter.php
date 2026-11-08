<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Внес на прочитан извод: извод + ставки (без дупликати), па автоматско поврзување */
class StatementImporter
{
    public function __construct(private TransactionMatcher $matcher)
    {
    }

    /** Bank's own id of the line, or a fingerprint of it — so the same line is never imported twice */
    public static function externalId(?BankAccount $account, array $t): string
    {
        return $t['external_id'] ?: md5(implode('|', [$account?->id, $t['date'], $t['type'], $t['amount'], $t['account'], $t['reference'], $t['purpose']]));
    }

    /**
     * Дали ставката е веќе увезена. Стари увози (MT940 пред 11.2026) како ID го користеа делот по „//“,
     * што не е уникатен (кај НЛБ може да е сопствената сметка) — затоа стар ID важи само со ист датум,
     * насока и износ.
     */
    public static function exists(User $user, ?BankAccount $account, string $externalId, array $t = []): bool
    {
        $legacy = array_values(array_filter($t['legacy_ids'] ?? []));

        return BankTransaction::where('user_id', $user->id)
            ->when($account, fn ($q) => $q->where('bank_account_id', $account->id))
            ->where(function ($q) use ($externalId, $legacy, $t) {
                $q->where('external_id', $externalId);
                if ($legacy && isset($t['date'], $t['amount'], $t['type'])) {
                    $q->orWhere(fn ($l) => $l->whereIn('external_id', $legacy)->whereDate('date', $t['date'])
                        ->where('type', $t['type'])->whereBetween('amount', [(float) $t['amount'] - 0.005, (float) $t['amount'] + 0.005]));
                }
            })
            ->exists();
    }

    /** @return array{statement: BankStatement, imported: int, duplicates: int, matched: int, suggested: int} */
    public function import(User $user, ?BankAccount $account, array $parsed, string $source, ?string $fileName = null): array
    {
        return DB::transaction(function () use ($user, $account, $parsed, $source, $fileName) {
            $currency = $parsed['currency'] ?? $account?->currency ?? 'MKD';
            $statement = BankStatement::create([
                'user_id' => $user->id,
                'bank_account_id' => $account?->id,
                'number' => $parsed['number'],
                'date' => $parsed['date'] ?? now()->toDateString(),
                'currency' => $currency,
                'opening_balance' => $parsed['opening'],
                'closing_balance' => $parsed['closing'],
                'source' => $source,
                'file_name' => $fileName,
            ]);

            // The statement number doubles as the old „батч“ number (required on bank_transactions)
            $year = (int) substr($statement->date->toDateString(), 0, 4);
            $batchNumber = is_numeric($parsed['number'] ?? null)
                ? (int) $parsed['number']
                : (int) BankTransaction::where('user_id', $user->id)->where('batch_year', $year)->max('batch_number') + 1;
            if (!$statement->number) {
                $statement->update(['number' => $batchNumber . '/' . $year]);
            }

            $counts = ['imported' => 0, 'duplicates' => 0, 'matched' => 0, 'suggested' => 0];
            foreach ($parsed['transactions'] as $t) {
                $externalId = self::externalId($account, $t);
                if (self::exists($user, $account, $externalId, $t)) {
                    $counts['duplicates']++;
                    continue;
                }

                $tx = BankTransaction::create([
                    'user_id' => $user->id,
                    'bank_account_id' => $account?->id,
                    'bank_statement_id' => $statement->id,
                    'type' => $t['type'],
                    'amount' => $t['amount'],
                    'currency' => in_array($t['currency'] ?? $currency, ['MKD', 'EUR', 'USD'], true) ? ($t['currency'] ?? $currency) : 'MKD',
                    'date' => $t['date'],
                    'description' => $t['purpose'],
                    'reference' => $t['reference'],
                    'counterparty_name' => $t['name'],
                    'counterparty_account' => $t['account'],
                    'counterparty_tax_number' => $t['tax_number'],
                    'payment_reference' => $t['reference'],
                    'external_id' => $externalId,
                    'batch_id' => 'stmt-' . $statement->id,
                    'batch_number' => $batchNumber,
                    'batch_year' => $year,
                ]);
                $counts['imported']++;

                $status = $this->matcher->match($tx);
                if ($status === 'matched') {
                    $counts['matched']++;
                } elseif ($status === 'suggested') {
                    $counts['suggested']++;
                }
            }

            $statement->update(['batch_id' => 'stmt-' . $statement->id]);
            $statement->refreshTotals();

            return ['statement' => $statement->fresh()] + $counts;
        });
    }
}
