<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Стапки за пресметка на плата за една година */
class PayrollRate extends Model
{
    protected $fillable = ['year', 'pio', 'health', 'employment', 'additional', 'pit', 'personal_allowance', 'min_base', 'max_base', 'min_net_wage'];

    protected $casts = ['pio' => 'float', 'health' => 'float', 'employment' => 'float', 'additional' => 'float', 'pit' => 'float',
        'personal_allowance' => 'float', 'min_base' => 'float', 'max_base' => 'float', 'min_net_wage' => 'float'];

    public static function forYear(int $year): self
    {
        return static::where('year', '<=', $year)->orderByDesc('year')->first() ?? static::orderBy('year')->firstOrFail();
    }

    public function contributionRate(): float
    {
        return ($this->pio + $this->health + $this->employment + $this->additional) / 100;
    }
}
