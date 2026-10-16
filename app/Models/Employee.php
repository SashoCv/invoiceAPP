<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Вработен */
class Employee extends Model
{
    protected $fillable = ['user_id', 'name', 'embg', 'position', 'cost_center_id', 'start_date', 'end_date', 'hours_per_week', 'salary_basis', 'salary', 'bank_account', 'bank_name', 'personal_allowance'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'salary' => 'float', 'hours_per_week' => 'float', 'personal_allowance' => 'boolean'];
}
