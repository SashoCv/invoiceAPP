<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Ревизорска трага: секое создавање, промена и бришење се запишува (кој, кога, што).
 * Actor = the logged-in person (an accountant working for the company, or the owner).
 */
trait Audited
{
    protected static array $auditIgnore = ['updated_at', 'created_at', 'paid_amount'];

    public static function bootAudited(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', $m->getAttributes()));
        static::updated(function ($m) {
            $changes = [];
            foreach ($m->getChanges() as $k => $v) {
                if (!in_array($k, static::$auditIgnore, true)) {
                    $changes[$k] = [$m->getOriginal($k), $v];
                }
            }
            if ($changes) {
                $m->writeAudit('updated', $changes);
            }
        });
        static::deleted(fn ($m) => $m->writeAudit('deleted', null));
    }

    protected function writeAudit(string $action, ?array $changes): void
    {
        $owner = $this->user_id ?? null;
        if (!$owner || (method_exists($this, 'shouldAudit') && !$this->shouldAudit())) {
            return;
        }
        try {
            DB::table('activity_log')->insert([
                'user_id' => $owner,
                'actor_id' => session('accountant_from') ?? auth()->id(),
                'action' => $action,
                'subject_type' => $this->getMorphClass(),
                'subject_id' => $this->getKey(),
                'label' => method_exists($this, 'auditLabel') ? $this->auditLabel() : null,
                'changes' => $changes ? json_encode(array_map(fn ($v) => is_object($v) ? (string) $v : $v, $changes), JSON_UNESCAPED_UNICODE) : null,
                'ip' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Never block the business action because of the log
        }
    }
}
