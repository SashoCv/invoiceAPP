<?php

namespace App\Services\Bank;

use App\Models\BankAccount;
use RuntimeException;

/**
 * Стопанска банка — корпоративно API (JSON). Чека техничка документација и тест пристап од банката;
 * тогаш овде се мапираат нивните полиња во обликот на StatementParser.
 */
class StopanskaApiSource implements StatementSource
{
    public function fetch(BankAccount $account, string $from, string $to): array
    {
        throw new RuntimeException(__('bank.api_not_available', ['bank' => 'Стопанска банка']));
    }
}
