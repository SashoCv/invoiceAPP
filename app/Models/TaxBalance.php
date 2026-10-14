<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Даночен биланс (ДБ / ДБ-ВП) за година */
class TaxBalance extends Model
{
    protected $fillable = ['user_id', 'year', 'adjustments', 'advances_paid', 'regime', 'status'];

    protected $casts = ['adjustments' => 'array', 'advances_paid' => 'float'];
}
