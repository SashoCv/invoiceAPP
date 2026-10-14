<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Извод: почетно салдо + приливи − одливи = крајно салдо */
class BankStatement extends Model
{
    protected $fillable = ['user_id', 'bank_account_id', 'number', 'date', 'currency', 'opening_balance', 'closing_balance', 'total_in', 'total_out', 'source', 'file_name', 'batch_id'];

    protected $casts = [
        'date' => 'date',
        'opening_balance' => 'float',
        'closing_balance' => 'float',
        'total_in' => 'float',
        'total_out' => 'float',
    ];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function refreshTotals(): void
    {
        $this->update([
            'total_in' => $this->transactions()->where('type', 'income')->sum('amount'),
            'total_out' => $this->transactions()->where('type', 'expense')->sum('amount'),
        ]);
    }

    /** Почетно + приливи − одливи = крајно? (null кога банката не дала салда) */
    public function balanceDifference(): ?float
    {
        if ($this->opening_balance === null || $this->closing_balance === null) {
            return null;
        }

        return round($this->opening_balance + $this->total_in - $this->total_out - $this->closing_balance, 2);
    }
}
