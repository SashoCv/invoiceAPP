<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceipt extends Model
{
    use \App\Models\Concerns\RespectsLockedPeriod;

    use \App\Models\Concerns\Audited;

    protected $fillable = [
        'user_id',
        'receipt_number',
        'type',
        'invoice_id',
        'supplier_id',
        'supplier_document',
        'incoming_invoice_id',
        'date',
        'notes',
        'total_cost',
        'dependent_costs',
    ];

    public const TYPES = ['purchase', 'customer_return', 'opening'];

    protected $casts = [
        'date' => 'date',
        'total_cost' => 'decimal:2',
        'dependent_costs' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'reference_id')
            ->where('reference_type', 'goods_receipt');
    }

    public static function generateReceiptNumber(int $userId): string
    {
        $lastReceipt = static::where('user_id', $userId)->orderByDesc('id')->first();
        $nextSeq = $lastReceipt ? ((int) str_replace('PR-', '', $lastReceipt->receipt_number)) + 1 : 1;

        return 'PR-' . $nextSeq;
    }

    public function supplier(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Client::class, 'supplier_id');
    }

    public function incomingInvoice(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(IncomingInvoice::class);
    }

    public function auditLabel(): string
    {
        return 'Приемница ' . $this->receipt_number;
    }
}
