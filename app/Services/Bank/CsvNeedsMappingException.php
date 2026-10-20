<?php

namespace App\Services\Bank;

use RuntimeException;

/** A CSV whose columns could not be recognised — carries the table so the user can pick them */
class CsvNeedsMappingException extends RuntimeException
{
    public function __construct(string $message, public readonly array $csv)
    {
        parent::__construct($message);
    }
}
