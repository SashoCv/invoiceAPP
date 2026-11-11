<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncomingInvoice extends Model
{
    use \App\Models\Concerns\RespectsLockedPeriod;

    /** Смее да се менува и во заклучен период (плаќање, документ кон ставката) */
    protected array $lockFree = ['status', 'paid_amount', 'paid_date', 'efaktura_status_code', 'efaktura_euid'];

    use \App\Models\Concerns\Audited;

    protected $fillable = [
        'expense_category_id',
        'efaktura_euid',
        'efaktura_status_code',
        'kind',
        'document_type',
        'related_incoming_invoice_id',
        'vat_regime',
        'reverse_charge_rate',
        'cost_center_id',
        'user_id',
        'client_id',
        'supplier_name',
        'invoice_number',
        'amount',
        'currency',
        'date',
        'due_date',
        'status',
        'paid_date',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'date' => 'date',
        'due_date' => 'date',
        'paid_date' => 'date',
        'reverse_charge_rate' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(IncomingInvoice::class, 'related_incoming_invoice_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** Пренесување на даночна обврска во земјата (чл. 32-а): ДДВ го пресметува примателот */
    public function isReverseCharge(): bool
    {
        return $this->vat_regime === 'reverse_charge';
    }

    public function items(): HasMany
    {
        return $this->hasMany(IncomingInvoiceItem::class);
    }

    public function auditLabel(): string
    {
        return 'Влезна фактура ' . $this->invoice_number;
    }

    public function expenseCategory(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }
}
