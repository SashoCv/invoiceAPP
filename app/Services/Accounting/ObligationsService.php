<?php

namespace App\Services\Accounting;

use App\Models\User;
use Carbon\Carbon;

/**
 * Обврски овој месец — what the company has to file or pay and by when, so the work
 * comes to the user on the dashboard instead of them searching the menu.
 * Each module adds its own items (ДДВ, е-ПДД, МПИН, извод…).
 */
class ObligationsService
{
    public function __construct(private VatService $vat)
    {
    }

    /** @return array<int, array{key: string, title: string, detail: ?string, due: ?string, days_left: ?int, url: string, level: string}> */
    public function for(User $user, ?Carbon $today = null): array
    {
        $today ??= now();
        $agency = $user->agency;
        $items = [];

        // ДДВ: обврзник → ДДВ-04 до 25-ти; не-обврзник → праг за регистрација
        if ($agency && $agency->vat_status === 'payer') {
            $r = VatService::nextReturn($agency, $today);
            $items[] = $this->item('vat_return', __('vat.next_return', ['period' => $r['label']]), __('vat.return_hint'), $r['due'], $r['days_left'], $user->hasAccounting() ? '/accounting/vat' : '/settings/tax');
        } elseif ($agency) {
            $t = $this->vat->threshold($user, $today);
            if ($t['crossed']) {
                $items[] = $this->item('vat_registration', __('vat.deadline', ['date' => Carbon::parse($t['crossed']['deadline'])->format('d.m.Y')]),
                    __('vat.liable_from', ['date' => Carbon::parse($t['crossed']['liable_from'])->format('d.m.Y')]), $t['crossed']['deadline'], $t['crossed']['days_left'], '/settings/tax', 'danger');
            } elseif ($t['level'] !== 'ok') {
                $items[] = $this->item('vat_threshold', __('vat.meter_title') . ': ' . $t['percent'] . '%', __('vat.meter_warning'), null, null, '/settings/tax', 'warning');
            }
        }

        foreach (app()->tagged('obligations') as $provider) {
            array_push($items, ...$provider->obligations($user, $today));
        }

        usort($items, fn ($a, $b) => [$a['due'] === null, $a['due']] <=> [$b['due'] === null, $b['due']]);

        return $items;
    }

    public function item(string $key, string $title, ?string $detail, ?string $due, ?int $daysLeft, string $url, ?string $level = null): array
    {
        $level ??= $daysLeft === null ? 'info' : ($daysLeft < 0 ? 'danger' : ($daysLeft <= 5 ? 'warning' : 'info'));

        return ['key' => $key, 'title' => $title, 'detail' => $detail, 'due' => $due, 'days_left' => $daysLeft, 'url' => $url, 'level' => $level];
    }
}
