<?php

namespace App\Console\Commands;

use App\Models\BankTransaction;
use App\Services\Bank\TransactionMatcher;
use Illuminate\Console\Command;

/** Повторно автоматско поврзување на неповрзаните ставки од изводите (по промена на правилата) */
class RematchBankTransactions extends Command
{
    protected $signature = 'bank:rematch {user? : само за овој корисник}';

    protected $description = 'Match unmatched bank statement items to invoices / categories again';

    public function handle(TransactionMatcher $matcher): int
    {
        $counts = [];
        BankTransaction::whereIn('match_status', ['unmatched', 'suggested'])
            ->when($this->argument('user'), fn ($q, $u) => $q->where('user_id', $u))
            ->orderBy('id')->each(function (BankTransaction $tx) use ($matcher, &$counts) {
                $tx->match_status = 'unmatched';
                $status = $matcher->match($tx);
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            });
        $this->info(json_encode($counts));

        return self::SUCCESS;
    }
}
