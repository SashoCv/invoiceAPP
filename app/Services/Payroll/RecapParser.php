<?php

namespace App\Services\Payroll;

use Smalot\PdfParser\Parser;

/**
 * Чита „Рекапитулација за утврдување на аконтација на данок на доход“ (PDF од е-ПДД):
 * број, датум, статус, ЕДБ, вкупно бруто / данок / нето, број на ставки и фолио број за плаќање.
 */
class RecapParser
{
    public function parse(string $path): array
    {
        $text = (new Parser())->parseFile($path)->getText();
        $num = fn (string $s) => (float) str_replace(['.', ','], ['', '.'], $s);

        $result = ['number' => null, 'date' => null, 'status' => null, 'tax_number' => null, 'gross' => null, 'tax' => null, 'net' => null, 'items' => null, 'folio' => null];

        // Број / Датум / Статус — the values follow the three labels
        if (preg_match('/Статус:\s*(\d{9,15})\s+(\d{2}\.\d{2}\.\d{4})\s+(\S+)/u', $text, $m)
            || preg_match('/Број:?\s*(\d{9,15}).*?(\d{2}\.\d{2}\.\d{4}).*?Статус:?\s*(\S+)/us', $text, $m)) {
            [$result['number'], $result['date'], $result['status']] = [$m[1], \Carbon\Carbon::createFromFormat('d.m.Y', $m[2])->toDateString(), $m[3]];
        }
        if (preg_match('/ЕДБ\/ЕМБГ:\s*(\d{13})/u', $text, $m)) {
            $result['tax_number'] = $m[1];
        }
        // Вкупно пресметано од обврзник: бруто, неоданочив износ, (одбитоци), данок, нето, ставки
        if (preg_match('/Вкупно пресметано од обврзник\s+([\d.]+)\s+([\d.]+)\s+(?:([\d.]+)\s+)?([\d.]+)\s+([\d.]+)\s+(\d+)/u', $text, $m)) {
            $result['gross'] = $num($m[1]);
            $result['tax'] = $num($m[4]);
            $result['net'] = $num($m[5]);
            $result['items'] = (int) $m[6];
        }
        if (preg_match('/\b(\d{22})\b/', $text, $m)) {
            $result['folio'] = $m[1];
        }

        return $result;
    }
}
