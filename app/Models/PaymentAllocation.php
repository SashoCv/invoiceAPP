<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Дел од уплата / исплата распределен на еден документ (фактура, влезна фактура, е-ПДД) */
class PaymentAllocation extends Model
{
    use \App\Models\Concerns\RespectsLockedPeriod;

    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'source_type', 'source_id', 'document_type', 'document_id', 'amount', 'date', 'kind', 'note'];

    protected $casts = [
        'amount' => 'float',
        'date' => 'date',
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    public function auditLabel(): string
    {
        return 'Плаќање ' . $this->amount;
    }
}
