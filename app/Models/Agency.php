<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agency extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\LockedPeriod::forget());
    }

    use \App\Models\Concerns\Audited;

    protected $fillable = [
        'user_id',
        'name',
        'address',
        'city',
        'postal_code',
        'country',
        'phone',
        'email',
        'website',
        'tax_number',
        'registration_number',
        'authorized_person',
        'logo',
        'display_currency',
        'vat_status',
        'vat_period',
        'vat_registered_from',
        'legal_form',
        'activity_code',
        'activity_description',
        'signatory_name',
        'signatory_embg',
        'signatory_role',
        'signatory_address',
        'signatory_email',
        'signatory_phone',
        'accountant_name',
        'accountant_tax_number',
        'accountant_address',
        'accountant_email',
        'accountant_phone',
        'vat_checklist',
        'books_from',
        'locked_until',
        'account_mapping',
        'posted_at',
        'cash_max',
        'card_commission_rate',
        'travel_per_diem',
        'travel_km_rate',
    ];

    protected $casts = [
        'vat_registered_from' => 'date',
        'vat_checklist' => 'array',
        'books_from' => 'date',
        'locked_until' => 'date',
        'account_mapping' => 'array',
        'posted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    /** Трговец поединец (ТП): данок на личен доход од вршење дејност наместо данок на добивка */
    public function isSoleTrader(): bool
    {
        $form = mb_strtoupper(preg_replace('/[\s.]/u', '', (string) $this->legal_form));

        return in_array($form, ['ТП', 'TP', 'ТРГОВЕЦПОЕДИНЕЦ'], true);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if ($this->logo) {
            return asset('storage/' . $this->logo);
        }
        return null;
    }

    public function auditLabel(): string
    {
        return 'Фирма ' . $this->name;
    }
}
