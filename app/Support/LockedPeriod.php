<?php

namespace App\Support;

use App\Models\Agency;

/** „Заклучено до“ по корисник, кеширано во рамки на барањето (се брише кога фирмата се зачувува) */
class LockedPeriod
{
    private static array $cache = [];

    public static function until(int $userId): ?string
    {
        if (!array_key_exists($userId, self::$cache)) {
            $v = Agency::where('user_id', $userId)->value('locked_until');
            self::$cache[$userId] = $v ? \Carbon\Carbon::parse($v)->toDateString() : null;
        }

        return self::$cache[$userId];
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
