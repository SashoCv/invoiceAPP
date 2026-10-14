<?php

namespace App\Services\Bank;

use App\Models\BankAccount;

/**
 * Извор на изводи по API од банка. Секоја банка (Стопанска, НЛБ, Комерцијална…) добива свој
 * адаптер што ги враќа изводите во обликот на StatementParser, па увозот и поврзувањето се исти.
 * Пристапот го договара секоја фирма со својата банка; клучевите се чуваат шифрирано по сметка.
 */
interface StatementSource
{
    /** @return array<int, array> parsed statements (see StatementParser) for the period */
    public function fetch(BankAccount $account, string $from, string $to): array;
}
