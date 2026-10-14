<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Налог за книжење (дневник) */
class JournalEntry extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'number', 'date', 'kind', 'doc_type', 'source_key', 'description'];

    protected $casts = ['date' => 'date'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function auditLabel(): string
    {
        return 'Налог ' . $this->number . ' ' . $this->description;
    }

    /** Automatic entries are rebuilt from documents — the documents carry the history */
    public function shouldAudit(): bool
    {
        return $this->kind !== 'auto';
    }
}
