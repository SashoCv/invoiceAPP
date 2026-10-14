<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Платна листа на еден вработен во пресметката */
class PayrollItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['payroll_run_id', 'employee_id', 'hours', 'gross', 'pio', 'health', 'employment', 'additional', 'allowance', 'tax_base', 'pit', 'net'];

    protected $casts = ['gross' => 'float', 'pio' => 'float', 'health' => 'float', 'employment' => 'float', 'additional' => 'float',
        'allowance' => 'float', 'tax_base' => 'float', 'pit' => 'float', 'net' => 'float', 'hours' => 'float'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
