<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $fillable = [
        'date',
        'currency_code',
        'rate',
        'unit',
    ];

    protected $casts = [
        'date' => 'date',
        'rate' => 'decimal:6',
        'unit' => 'integer',
    ];

    public function scopeForDate(Builder $query, $date): Builder
    {
        return $query->where('date', $date);
    }

    public function scopeForCurrency(Builder $query, string $code): Builder
    {
        return $query->where('currency_code', $code);
    }

    /** Датуми за кои веќе е пробано повлекување во ова барање (да не се удира НБРМ за секоја ставка) */
    private static array $fetched = [];

    /**
     * Среден курс на НБРМ на датумот, или последниот пред него (викенд, празник).
     * Ако во базата нема курс за тој период (стар извод, увоз на почетни состојби), се повлекува од
     * НБРМ за 10-те дена до датумот — никогаш не се смета 1 EUR = 1 ден.
     */
    public static function getRate(string $currencyCode, $date = null): ?float
    {
        if ($currencyCode === 'MKD') {
            return 1.0;
        }
        $date = $date ? Carbon::parse($date) : Carbon::today();
        if ($date->isFuture()) {
            $date = Carbon::today();
        }

        $rate = static::latestOn($currencyCode, $date);
        // Нема курс, или последниот е постар од 5 дена пред датумот → повлечи од НБРМ
        if (!$rate || $rate->date->lt($date->copy()->subDays(5))) {
            static::fetchRange($date->copy()->subDays(10), $date);
            $rate = static::latestOn($currencyCode, $date) ?? $rate;
        }

        return $rate ? (float) $rate->rate / max(1, $rate->unit) : null;
    }

    private static function latestOn(string $currencyCode, Carbon $date): ?self
    {
        return static::where('currency_code', $currencyCode)
            ->where('date', '<=', $date->toDateString())
            ->orderByDesc('date')
            ->first();
    }

    /** Курсна листа на НБРМ за период; враќа колку курсеви се зачувани */
    public static function fetchRange(Carbon $from, Carbon $to): int
    {
        $key = $from->toDateString() . '|' . $to->toDateString();
        if (isset(self::$fetched[$key])) {
            return 0;
        }
        self::$fetched[$key] = true;

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(15)->get('https://www.nbrm.mk/KLServiceNOV/GetExchangeRate', [
                'StartDate' => $from->format('d.m.Y'),
                'EndDate' => $to->format('d.m.Y'),
                'format' => 'json',
            ]);
            if (!$response->successful()) {
                return 0;
            }
            $count = 0;
            foreach ((array) $response->json() as $entry) {
                $code = trim($entry['oznaka'] ?? '');
                $rate = (float) ($entry['sreden'] ?? 0);
                $day = isset($entry['datum']) ? Carbon::parse($entry['datum'])->toDateString() : null;
                if (!$code || $rate <= 0 || !$day) {
                    continue;
                }
                static::updateOrCreate(['date' => $day, 'currency_code' => $code], ['rate' => $rate, 'unit' => (int) ($entry['nomin'] ?? 1) ?: 1]);
                $count++;
            }

            return $count;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('NBRM rates fetch failed', ['from' => $key, 'error' => $e->getMessage()]);

            return 0;
        }
    }
}
