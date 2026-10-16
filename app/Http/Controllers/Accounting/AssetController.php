<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\FixedAsset;
use App\Models\IncomingInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Основни средства: регистар, групи и стапки по Номенклатурата, амортизација, расходување */
class AssetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $at = $request->get('at', now()->toDateString());
        $year = (int) substr($at, 0, 4);

        $assets = FixedAsset::where('user_id', $user->id)->orderBy('acquired_at')->get()->map(function (FixedAsset $a) use ($at, $year) {
            $schedule = $a->schedule($at);
            $thisYear = array_sum(array_filter($schedule, fn ($k) => str_starts_with($k, (string) $year), ARRAY_FILTER_USE_KEY));

            return $a->toArray() + [
                'group_name' => config('fixed_assets.groups')[$a->group_code]['name'] ?? '',
                'accumulated' => round($a->opening_depreciation + array_sum($schedule), 2),
                'depreciation_year' => round($thisYear, 2),
                'book_value' => $a->bookValue($at),
            ];
        });

        return Inertia::render('Accounting/Assets/Index', [
            'assets' => $assets,
            'groups' => collect(config('fixed_assets.groups'))->map(fn ($g, $k) => ['code' => $k, 'name' => $g['name'], 'rate' => $g['rate']])->values(),
            'at' => $at,
            'totals' => ['cost' => round($assets->sum('cost'), 2), 'accumulated' => round($assets->sum('accumulated'), 2), 'book_value' => round($assets->sum('book_value'), 2), 'year' => round($assets->sum('depreciation_year'), 2)],
            'costCenters' => \App\Models\CostCenter::where('user_id', $user->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'invoices' => IncomingInvoice::where('user_id', $user->id)->where('kind', 'asset')->orderByDesc('date')->get(['id', 'invoice_number', 'supplier_name', 'amount', 'date']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        FixedAsset::create($this->validated($request) + ['user_id' => $request->user()->id]);

        return back()->with('success', __('assets.saved'));
    }

    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        abort_unless($asset->user_id === $request->user()->id, 403);
        $asset->update($this->validated($request));

        return back()->with('success', __('assets.saved'));
    }

    public function destroy(Request $request, FixedAsset $asset): RedirectResponse
    {
        abort_unless($asset->user_id === $request->user()->id, 403);
        $asset->delete();

        return back()->with('success', __('assets.deleted'));
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'inventory_number' => ['nullable', 'string', 'max:30'],
            'group_code' => ['required', 'in:' . implode(',', array_keys(config('fixed_assets.groups')))],
            'rate' => ['required', 'numeric', 'min:0'],
            'acquired_at' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'min:0.01'],
            'opening_depreciation' => ['nullable', 'numeric', 'min:0'],
            'disposed_at' => ['nullable', 'date', 'after_or_equal:acquired_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'incoming_invoice_id' => ['nullable', 'integer'],
            'cost_center_id' => ['nullable', \Illuminate\Validation\Rule::exists('cost_centers', 'id')->where('user_id', $request->user()->id)],
        ]);
        // Group codes contain a dot (2.4), so read the array instead of config() dot notation
        $base = config('fixed_assets.groups')[$v['group_code']]['rate'];
        if ($v['rate'] > $base * (1 + config('fixed_assets.max_increase')) + 0.001) {
            throw ValidationException::withMessages(['rate' => __('assets.rate_too_high', ['max' => $base * 1.5])]);
        }
        $v['opening_depreciation'] = $v['opening_depreciation'] ?? 0;

        return $v;
    }
}
