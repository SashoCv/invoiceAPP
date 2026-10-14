<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agency extends Model
{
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
    ];

    protected $casts = [
        'vat_registered_from' => 'date',
        'vat_checklist' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    public function getLogoUrlAttribute(): ?string
    {
        if ($this->logo) {
            return asset('storage/' . $this->logo);
        }
        return null;
    }
}
