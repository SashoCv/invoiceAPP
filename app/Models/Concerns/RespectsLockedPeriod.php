<?php

namespace App\Models\Concerns;

use App\Models\Agency;

/**
 * Заклучен период (Подесувања → затворање / ДДВ поднесен): документ со датум до „заклучено до“
 * не може да се внесе, измени ни избрише — ниту од екран, ниту од увоз на извод, ниту од поврзување.
 * Важи и за стариот и за новиот датум (да не се „извлече“ документ од заклучен период).
 *
 * Моделот може да ги наведе полињата што смеат да се менуваат и во заклучен период ($lockFree),
 * на пр. статус на плаќање на влезна фактура.
 */
trait RespectsLockedPeriod
{
    public static function bootRespectsLockedPeriod(): void
    {
        static::creating(fn ($m) => $m->assertPeriodOpen([$m->lockDate()]));
        static::updating(function ($m) {
            $free = property_exists($m, 'lockFree') ? $m->lockFree : [];
            $changed = array_diff(array_keys($m->getDirty()), array_merge($free, ['updated_at']));
            if ($changed !== []) {
                $m->assertPeriodOpen([$m->lockDate(true), $m->lockDate()]);
            }
        });
        static::deleting(fn ($m) => $m->assertPeriodOpen([$m->lockDate(true)]));
    }

    /** Датумот е во заклучен период? */
    public function inLockedPeriod(): bool
    {
        $locked = \App\Support\LockedPeriod::until((int) $this->user_id);
        $date = $this->lockDate();

        return $locked && $date && $date <= $locked;
    }

    private function lockDate(bool $original = false): ?string
    {
        $column = property_exists($this, 'lockDateColumn') ? $this->lockDateColumn : 'date';
        $value = $original ? $this->getOriginal($column) : $this->getAttribute($column);

        return $value ? \Carbon\Carbon::parse($value)->toDateString() : null;
    }

    private function assertPeriodOpen(array $dates): void
    {
        if (!$this->user_id || !($locked = \App\Support\LockedPeriod::until((int) $this->user_id))) {
            return;
        }
        foreach (array_filter($dates) as $date) {
            if ($date <= $locked) {
                throw new \App\Exceptions\PeriodLockedException(__('books.period_locked', ['date' => \Carbon\Carbon::parse($locked)->format('d.m.Y')]));
            }
        }
    }
}
