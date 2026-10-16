<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Патен налог за службено патување и неговата пресметка:
 *  - дневници по времетраење: до 8 часа нема, 8–12 часа половина, над 12 часа цела;
 *    за повеќедневно патување секои 24 часа цела дневница, плус остатокот по истото правило;
 *  - намалување на дневницата кога храната / сместувањето се обезбедени (%);
 *  - сопствено возило: км × износ по км (30% од цената на литар гориво), сметки за сместување и превоз.
 */
class TravelOrder extends Model
{
    use \App\Models\Concerns\Audited;

    public const TRANSPORTS = ['own_car', 'company_car', 'bus', 'train', 'plane', 'other'];

    protected $fillable = [
        'user_id', 'number', 'date', 'employee_id', 'person', 'position', 'destination', 'country', 'purpose', 'transport', 'vehicle',
        'departure_at', 'return_at', 'per_diem_rate', 'per_diem_currency', 'per_diem_count', 'per_diem_reduction',
        'km', 'km_rate', 'accommodation', 'transport_cost', 'other_costs', 'advance', 'status', 'settled_at', 'report', 'cost_center_id',
    ];

    protected $casts = [
        'date' => 'date',
        'departure_at' => 'datetime',
        'return_at' => 'datetime',
        'settled_at' => 'date',
        'per_diem_rate' => 'float',
        'per_diem_count' => 'float',
        'per_diem_reduction' => 'float',
        'km' => 'float',
        'km_rate' => 'float',
        'accommodation' => 'float',
        'transport_cost' => 'float',
        'other_costs' => 'float',
        'advance' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function cashEntries(): HasMany
    {
        return $this->hasMany(CashEntry::class);
    }

    public function traveller(): string
    {
        return $this->employee?->name ?: (string) $this->person;
    }

    /** Број на дневници од времетраењето на патувањето */
    public static function perDiemsFor(?Carbon $from, ?Carbon $to): float
    {
        if (!$from || !$to || $to->lte($from)) {
            return 0.0;
        }
        $hours = $from->diffInMinutes($to) / 60;
        $days = floor($hours / 24);
        $rest = $hours - $days * 24;
        $part = $rest > 12 ? 1.0 : ($rest >= 8 ? 0.5 : 0.0);

        return $days + $part;
    }

    public function perDiems(): float
    {
        return $this->per_diem_count !== null ? (float) $this->per_diem_count : self::perDiemsFor($this->departure_at, $this->return_at);
    }

    /** Дневници во денари (по курсот на НБРМ на денот на враќање за странство) */
    public function perDiemAmount(): float
    {
        $amount = $this->perDiems() * $this->per_diem_rate * (1 - $this->per_diem_reduction / 100);
        if ($this->per_diem_currency !== 'MKD' && $amount > 0) {
            $amount = (new \App\Services\CurrencyConverter())->convert($amount, $this->per_diem_currency, 'MKD', ($this->return_at ?? $this->departure_at)->toDateString());
        }

        return round($amount, 2);
    }

    public function kmAmount(): float
    {
        return round($this->km * $this->km_rate, 2);
    }

    /** Вкупно трошоци по патниот налог (ден.) */
    public function total(): float
    {
        return round($this->perDiemAmount() + $this->kmAmount() + $this->accommodation + $this->transport_cost + $this->other_costs, 2);
    }

    /** За доплата на патникот (+) или за враќање од аконтацијата (−) */
    public function balance(): float
    {
        return round($this->total() - $this->advance, 2);
    }

    public function auditLabel(): string
    {
        return 'Патен налог ' . $this->number;
    }
}
