<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Пресметка на плата за месец (МПИН) */
class PayrollRun extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'period', 'payment_date', 'gross', 'contributions', 'pit', 'net', 'status'];

    protected $casts = ['payment_date' => 'date', 'gross' => 'float', 'contributions' => 'float', 'pit' => 'float', 'net' => 'float'];

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function auditLabel(): string
    {
        return 'Плата ' . $this->period;
    }
}
