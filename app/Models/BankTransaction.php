<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransaction extends Model
{
    use \App\Models\Concerns\RespectsLockedPeriod;

    /** Смее да се менува и во заклучен период (плаќање, документ кон ставката) */
    protected array $lockFree = ['match_suggestion', 'document_path', 'document_name', 'document_uploaded_at'];

    use \App\Models\Concerns\Audited;

    protected $fillable = [
        'user_id',
        'bank_account_id',
        'invoice_id',
        'client_id',
        'type',
        'amount',
        'currency',
        'date',
        'description',
        'reference',
        'batch_id',
        'batch_number',
        'batch_year',
        'bank_statement_id',
        'counterparty_name',
        'counterparty_account',
        'counterparty_tax_number',
        'payment_reference',
        'external_id',
        'match_status',
        'match_suggestion',
        'document_path',
        'document_name',
        'document_uploaded_at',
        'category',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date' => 'date',
            'match_suggestion' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function allocations(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(PaymentAllocation::class, 'source');
    }

    public function auditLabel(): string
    {
        return 'Ставка од извод ' . $this->amount;
    }
}
