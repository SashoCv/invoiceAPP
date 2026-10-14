<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * е-ПДД пресметка за исплата на физички лица. По прифаќање УЈП издава Рекапитулација
 * (број, статус, фолио број); се плаќа со еден збирен налог со фолио бројот, а банката
 * ги распределува нето износите до лицата и данокот до буџетот.
 */
class PddCalculation extends Model
{
    use \App\Models\Concerns\Audited;

    public const STATUSES = ['draft', 'submitted', 'accepted', 'paid'];

    protected $fillable = [
        'user_id', 'number', 'payment_date', 'gross', 'tax', 'net', 'status', 'ujp_number', 'ujp_date', 'ujp_status',
        'folio_number', 'ujp_gross', 'ujp_tax', 'ujp_net', 'recap_path', 'paid_at', 'bank_transaction_id', 'notes',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'ujp_date' => 'date',
        'paid_at' => 'date',
        'gross' => 'float',
        'tax' => 'float',
        'net' => 'float',
        'ujp_gross' => 'float',
        'ujp_tax' => 'float',
        'ujp_net' => 'float',
    ];

    public function contracts(): HasMany
    {
        return $this->hasMany(ServiceContract::class);
    }

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    /** Recalculate totals from the contracts */
    public function refreshTotals(): void
    {
        $c = $this->contracts()->get();
        $this->update(['gross' => $c->sum('gross'), 'tax' => $c->sum('tax'), 'net' => $c->sum('net')]);
    }

    /** УЈП и нашата пресметка се разликуваат? */
    public function ujpMismatch(): bool
    {
        return $this->ujp_gross !== null
            && (abs($this->ujp_gross - $this->gross) > 1 || abs(($this->ujp_tax ?? 0) - $this->tax) > 1 || abs(($this->ujp_net ?? 0) - $this->net) > 1);
    }

    public function auditLabel(): string
    {
        return 'е-ПДД ' . $this->number;
    }
}
