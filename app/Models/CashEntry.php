<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Благајна: уплатница (in) или исплатница (out) */
class CashEntry extends Model
{
    use \App\Models\Concerns\RespectsLockedPeriod;

    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'number', 'type', 'date', 'amount', 'client_id', 'person', 'description', 'category', 'daily_fiscal_report_id', 'travel_order_id'];

    protected $casts = ['date' => 'date', 'amount' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function allocations(): MorphMany
    {
        return $this->morphMany(PaymentAllocation::class, 'source');
    }

    public function auditLabel(): string
    {
        return $this->number;
    }
}
