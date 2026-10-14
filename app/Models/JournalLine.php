<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ставка на налог: сметка, должи / побарува, партнер */
class JournalLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['journal_entry_id', 'user_id', 'date', 'account_code', 'debit', 'credit', 'partner_id', 'description'];

    protected $casts = ['date' => 'date', 'debit' => 'float', 'credit' => 'float'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'partner_id')->withTrashed();
    }
}
