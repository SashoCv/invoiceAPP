<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Вид приход за е-ПДД (S1.16 …) со стапка на данок и нормирани трошоци по период на важење */
class IncomeType extends Model
{
    protected $fillable = ['code', 'group_code', 'group_name', 'name', 'tax_rate', 'normalized_costs', 'contributions', 'valid_from', 'valid_to'];

    protected $casts = [
        'tax_rate' => 'float',
        'normalized_costs' => 'float',
        'contributions' => 'array',
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public static function validOn(string $code, $date): ?self
    {
        return static::where('code', $code)->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderByDesc('valid_from')->first();
    }
}
