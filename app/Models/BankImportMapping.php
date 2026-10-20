<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Remembered CSV column choice for one bank export layout (by header signature) */
class BankImportMapping extends Model
{
    protected $fillable = ['user_id', 'signature', 'mapping'];

    protected $casts = ['mapping' => 'array'];
}
