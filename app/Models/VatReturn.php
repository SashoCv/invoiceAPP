<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ДДВ-04 пријава за даночен период */
class VatReturn extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'period_from', 'period_to', 'fields', 'manual', 'status', 'submitted_at', 'journal_entry_id'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'submitted_at' => 'date', 'fields' => 'array', 'manual' => 'array'];

    public function auditLabel(): string
    {
        return 'ДДВ-04 ' . $this->period_from?->format('d.m.Y');
    }
}
