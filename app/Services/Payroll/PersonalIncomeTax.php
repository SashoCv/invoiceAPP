<?php

namespace App\Services\Payroll;

use App\Models\IncomeType;

/**
 * Пресметка на данок на личен доход за друг доход (договор на дело и сл.):
 *   основа = бруто − нормирани трошоци;  данок = основа × стапка;  нето = бруто − данок.
 * Од договорен нето износ бруто се добива обратно и се заокружува на цел денар како кај УЈП
 * (нето 150.000, S1.16 10% → бруто 166.667, данок 16.667).
 */
class PersonalIncomeTax
{
    public static function calculate(IncomeType $type, float $amount, string $basis): array
    {
        $rate = $type->tax_rate / 100;
        $norm = $type->normalized_costs / 100;

        if ($basis === 'net') {
            $gross = round($amount / (1 - $rate * (1 - $norm)));
            $net = round($amount);
            $normalized = round($gross * $norm);
            $tax = $gross - $net;
        } else {
            $gross = round($amount);
            $normalized = round($gross * $norm);
            $tax = round(($gross - $normalized) * $rate);
            $net = $gross - $tax;
        }

        return [
            'gross' => (float) $gross,
            'normalized_costs' => (float) $normalized,
            'tax_base' => (float) ($gross - $normalized),
            'tax' => (float) $tax,
            'net' => (float) $net,
        ];
    }
}
