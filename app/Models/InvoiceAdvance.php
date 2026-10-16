<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Авансна фактура одбиена во конечна фактура */
class InvoiceAdvance extends Model
{
    protected $fillable = ['invoice_id', 'advance_invoice_id', 'amount', 'base', 'tax'];

    protected $casts = ['amount' => 'float', 'base' => 'float', 'tax' => 'float'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function advanceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'advance_invoice_id');
    }
}
