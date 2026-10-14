<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Сметка од сметковниот план на фирмата */
class Account extends Model
{
    protected $fillable = ['user_id', 'code', 'name', 'class', 'group_code', 'is_custom', 'is_active'];

    protected $casts = ['is_custom' => 'boolean', 'is_active' => 'boolean', 'class' => 'integer'];

    /** Copy the prescribed chart (Сл. весник 174/2011) to a company the first time it is needed */
    public static function ensureChart(int $userId): void
    {
        if (static::where('user_id', $userId)->exists()) {
            return;
        }
        $data = json_decode(file_get_contents(database_path('data/chart_of_accounts_mk.json')), true);
        $now = now();
        $rows = array_map(fn ($a) => [
            'user_id' => $userId, 'code' => $a['code'], 'name' => $a['name'], 'class' => (int) $a['code'][0],
            'group_code' => substr($a['code'], 0, 2), 'is_custom' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $data['accounts']);
        foreach (array_chunk($rows, 200) as $chunk) {
            static::insert($chunk);
        }
    }

    public static function chartMeta(): array
    {
        $data = json_decode(file_get_contents(database_path('data/chart_of_accounts_mk.json')), true);

        return ['classes' => $data['classes'], 'groups' => $data['groups']];
    }
}
