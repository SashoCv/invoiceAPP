<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'color',
        'account_code',
        'sort_order',
    ];

    /** Сметки за трошоци што може да се изберат (контен план, класа 4: материјали, услуги, останати) */
    public const ACCOUNT_GROUPS = ['40', '41', '44'];

    /**
     * Конто за трошокот: избраното, или погодено од името на категоријата, или 449 (останати трошоци).
     * Погодувањето е само почетен предлог — корисникот или сметководителот го потврдува во Категории.
     */
    public function accountCode(): string
    {
        return $this->account_code ?: (self::guessAccount((string) $this->name) ?? '449');
    }

    public static function guessAccount(string $name): ?string
    {
        $n = mb_strtolower($name);
        $rules = [
            '414' => '/кирија|kirij|закуп|zakup|наем|naem|лизинг|lizing|rent/u',
            '411' => '/телефон|telefon|интернет|internet|мобил|mobil|пошт|\bpost\b|\ba1\b|телеком|telekom|phone/u',
            '403' => '/струја|struja|енергиј|energij|гориво|goriv|бензин|benzin|дизел|dizel|евн|evn|fuel/u',
            '415' => '/комунал|komunal|вода|voda|ѓубре|gjubre|парно|parno/u',
            '417' => '/реклам|reklam|маркетинг|marketing|facebook|google|instagram|оглас|oglas|промоц|promoc|саем|saem|ads/u',
            '444' => '/репрезент|reprezent/u',
            '445' => '/осигур|osigur|insurance/u',
            '443' => '/спонзор|sponzor|донац|donac/u',
            '440' => '/дневниц|dnevnic|патн|patn|службен|sluzben|ноќев|nokev|travel/u',
            '410' => '/транспорт|transport|достав|dostav|курир|kurir|карго|kargo|shipping/u',
            '413' => '/одржување|odrzuvanje|сервис|servis|поправк|popravk/u',
            '401' => '/канцелариски материјал|kancelariski material|материјал|material/u',
            '408' => '/ситен инвентар|siten inventar|автогуми|avtogumi/u',
            '447' => '/членарин|clenarin|членарина|такс|taks|котизац/u',
            '448' => '/лиценц|licenc|софтвер|softver|претплат|pretplat|aws|hosting|хостинг|домен|domen|subscription/u',
            '419' => '/сметковод|smetkovod|адвокат|advokat|нотар|notar|консулт|konsult|ревизиј|reviz|услуг|uslug|договор на дело|dogovor na delo/u',
        ];
        foreach ($rules as $code => $re) {
            if (preg_match($re, $n)) {
                return $code;
            }
        }

        return null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'category_id');
    }

    public function recurringExpenses(): HasMany
    {
        return $this->hasMany(RecurringExpense::class, 'category_id');
    }
}
