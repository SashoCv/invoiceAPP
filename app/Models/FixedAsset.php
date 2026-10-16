<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Основно средство. Праволиниска амортизација од првиот ден на наредниот месец по набавката
 * (Уредба 277/2019), до целосен отпис или до расходување / продажба.
 */
class FixedAsset extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'incoming_invoice_id', 'inventory_number', 'name', 'group_code', 'rate', 'acquired_at', 'cost', 'opening_depreciation', 'disposed_at', 'location', 'cost_center_id'];

    protected $casts = ['acquired_at' => 'date', 'disposed_at' => 'date', 'cost' => 'float', 'rate' => 'float', 'opening_depreciation' => 'float'];

    /** Месечна амортизација по месеци: ['2026-10' => 1234.56, …] до датумот */
    public function schedule(string $until): array
    {
        $monthly = round($this->cost * $this->rate / 100 / 12, 2);
        $left = round($this->cost - $this->opening_depreciation, 2);
        $month = $this->acquired_at->copy()->startOfMonth()->addMonth();
        $end = Carbon::parse($until)->endOfMonth();
        if ($this->disposed_at && $this->disposed_at->copy()->endOfMonth()->lt($end)) {
            $end = $this->disposed_at->copy()->endOfMonth();
        }
        $out = [];
        while ($month->lte($end) && $left > 0.005) {
            $amount = min($monthly, $left);
            $out[$month->format('Y-m')] = $amount;
            $left = round($left - $amount, 2);
            $month->addMonth();
        }

        return $out;
    }

    public function bookValue(string $at): float
    {
        return round($this->cost - $this->opening_depreciation - array_sum($this->schedule($at)), 2);
    }

    public function auditLabel(): string
    {
        return 'Основно средство ' . $this->name;
    }
}
