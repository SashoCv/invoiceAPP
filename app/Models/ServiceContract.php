<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Договор на дело со физичко лице — бруто, данок и нето по видот приход */
class ServiceContract extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = [
        'user_id', 'client_id', 'pdd_calculation_id', 'number', 'date', 'period_from', 'period_to', 'description',
        'income_type_code', 'amount_basis', 'gross', 'normalized_costs', 'tax_base', 'tax', 'net',
    ];

    protected $casts = [
        'date' => 'date',
        'period_from' => 'date',
        'period_to' => 'date',
        'gross' => 'float',
        'normalized_costs' => 'float',
        'tax_base' => 'float',
        'tax' => 'float',
        'net' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id')->withTrashed();
    }

    public function calculation(): BelongsTo
    {
        return $this->belongsTo(PddCalculation::class, 'pdd_calculation_id');
    }

    public function auditLabel(): string
    {
        return 'Договор ' . $this->number;
    }
}
