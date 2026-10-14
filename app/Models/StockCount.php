<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Попис на залиха: книговодствена и утврдена количина по артикл */
class StockCount extends Model
{
    protected $fillable = ['user_id', 'date', 'commission', 'status', 'items'];

    protected $casts = ['date' => 'date', 'items' => 'array'];
}
