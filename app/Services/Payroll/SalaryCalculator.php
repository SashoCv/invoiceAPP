<?php

namespace App\Services\Payroll;

use App\Models\PayrollRate;

/**
 * Пресметка на плата (Закон за придонеси и Закон за данокот на личен доход):
 *   придонеси = бруто × (ПИО + здравство + вработување + дополнително)   — на основица во границите
 *   даночна основа = бруто − придонеси − лично ослободување
 *   ПДД = даночна основа × стапка;  нето = бруто − придонеси − ПДД
 * Од договорена нето плата бруто се добива обратно и се заокружува на цел денар.
 */
class SalaryCalculator
{
    public static function fromGross(PayrollRate $r, float $gross, bool $allowance = true): array
    {
        $gross = round($gross);
        $base = $gross;
        if ($r->min_base && $base < $r->min_base) {
            $base = $r->min_base;
        }
        if ($r->max_base && $base > $r->max_base) {
            $base = $r->max_base;
        }
        $pio = round($base * $r->pio / 100);
        $health = round($base * $r->health / 100);
        $employment = round($base * $r->employment / 100);
        $additional = round($base * $r->additional / 100);
        $contrib = $pio + $health + $employment + $additional;
        $allow = $allowance ? min($r->personal_allowance, max(0, $gross - $contrib)) : 0;
        $taxBase = max(0, $gross - $contrib - $allow);
        $pit = round($taxBase * $r->pit / 100);

        return [
            'gross' => (float) $gross, 'pio' => (float) $pio, 'health' => (float) $health, 'employment' => (float) $employment,
            'additional' => (float) $additional, 'contributions' => (float) $contrib, 'allowance' => (float) $allow,
            'tax_base' => (float) $taxBase, 'pit' => (float) $pit, 'net' => (float) ($gross - $contrib - $pit),
        ];
    }

    public static function fromNet(PayrollRate $r, float $net, bool $allowance = true): array
    {
        $c = $r->contributionRate();
        $p = $r->pit / 100;
        $a = $allowance ? $r->personal_allowance : 0;
        $gross = ($net - $p * $a) / ((1 - $c) * (1 - $p));
        if ($gross * (1 - $c) - $a < 0) {
            $gross = $net / (1 - $c); // under the allowance: no tax
        }
        // Rounding can leave the net a denar off — nudge the gross until it matches
        $result = self::fromGross($r, round($gross), $allowance);
        for ($i = 0; $i < 5 && abs($result['net'] - round($net)) >= 1; $i++) {
            $result = self::fromGross($r, $result['gross'] + (round($net) - $result['net']), $allowance);
        }

        return $result;
    }
}
