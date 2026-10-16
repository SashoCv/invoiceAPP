<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Поставки за е-Фактура (УЈП) на фирмата */
class EfakturaSetting extends Model
{
    protected $fillable = ['user_id', 'environment', 'eujp_id', 'certificate_path', 'certificate_password', 'certificate_serial', 'certificate_subject', 'certificate_valid_to', 'auto_send', 'last_sync_at'];

    protected $hidden = ['certificate_password', 'certificate_path'];

    protected $casts = [
        'certificate_password' => 'encrypted',
        'certificate_valid_to' => 'date',
        'auto_send' => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    public function baseUrl(): string
    {
        return $this->environment === 'production' ? 'https://efaktura.ujp.gov.mk' : 'https://efakturatest.ujp.gov.mk';
    }

    public function isReady(): bool
    {
        return $this->eujp_id && $this->certificate_path && $this->certificate_serial;
    }
}
