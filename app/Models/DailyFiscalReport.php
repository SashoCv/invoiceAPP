<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Z-извештај (дневен фискален извештај) од фискалниот апарат:
 *  - mode „register“: прометот на касата — се додава на фактурите и е-трговијата, оди во ЕТ,
 *    ДДВ-04 (по стапки) и се книжи (готовина → благајна, картички → 127);
 *  - mode „day“: вкупниот промет на денот — го заменува дневниот промет во ЕТ (стар начин), без книжење.
 */
class DailyFiscalReport extends Model
{
    use \App\Models\Concerns\Audited;

    public const RATES = [18, 10, 5, 0];

    protected $fillable = [
        'user_id', 'date', 'mode', 'report_number', 'fiscal_device', 'amount',
        'gross_18', 'gross_10', 'gross_5', 'gross_0', 'cash', 'card', 'other', 'receipts', 'cost_center_id', 'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
        'gross_18' => 'float',
        'gross_10' => 'float',
        'gross_5' => 'float',
        'gross_0' => 'float',
        'cash' => 'float',
        'card' => 'float',
        'other' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashEntry(): HasOne
    {
        return $this->hasOne(CashEntry::class);
    }

    /** Промет по стапка: [стапка => [бруто, основа, ДДВ]]; без поделба по стапки целиот износ е 18% */
    public function byRate(): array
    {
        $split = (float) $this->gross_18 + (float) $this->gross_10 + (float) $this->gross_5 + (float) $this->gross_0;
        $out = [];
        foreach (self::RATES as $rate) {
            $gross = $split > 0 ? (float) $this->{"gross_{$rate}"} : ($rate === 18 ? (float) $this->amount : 0.0);
            if (abs($gross) < 0.005) {
                continue;
            }
            $base = round($gross / (1 + $rate / 100), 2);
            $out[$rate] = ['gross' => round($gross, 2), 'base' => $base, 'tax' => round($gross - $base, 2)];
        }

        return $out;
    }

    public function auditLabel(): string
    {
        return 'Z-извештај ' . ($this->report_number ?: $this->date?->format('d.m.Y'));
    }
}
