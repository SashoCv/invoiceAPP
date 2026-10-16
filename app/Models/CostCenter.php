<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Место на трошок (профитен центар): продавница, е-трговија, проект… */
class CostCenter extends Model
{
    use \App\Models\Concerns\Audited;

    protected $fillable = ['user_id', 'code', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function auditLabel(): string
    {
        return 'Место на трошок ' . $this->code;
    }
}
