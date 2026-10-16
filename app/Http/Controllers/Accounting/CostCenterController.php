<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CostCenter;
use App\Models\JournalLine;
use App\Services\Accounting\PostingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Места на трошок (профитни центри): шифрарник и резултат по место за период — приходи (класа 7),
 * набавна вредност (70) и трошоци (класа 4) од главната книга. Местото се избира на фактура,
 * влезна фактура, трошок, Z-извештај, патен налог, вработен (плата) и основно средство (амортизација).
 */
class CostCenterController extends Controller
{
    public function __construct(private PostingService $posting)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        $from = $request->get('from', now()->startOfYear()->toDateString());
        $to = $request->get('to', now()->toDateString());
        try {
            [$from, $to] = [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()];
        } catch (\Throwable) {
            [$from, $to] = [now()->startOfYear()->toDateString(), now()->toDateString()];
        }

        $rows = JournalLine::where('user_id', $user->id)->whereBetween('date', [$from, $to])
            ->where(fn ($q) => $q->where('account_code', 'like', '4%')->orWhere('account_code', 'like', '7%'))
            ->selectRaw('cost_center_id, LEFT(account_code, 2) as grp, SUM(debit) - SUM(credit) as saldo')
            ->groupBy('cost_center_id', 'grp')->get();

        $centers = CostCenter::where('user_id', $user->id)->orderBy('code')->get();
        $report = [];
        foreach ($rows as $r) {
            $key = $r->cost_center_id ?? 0;
            $report[$key] ??= ['revenue' => 0.0, 'cogs' => 0.0, 'expenses' => 0.0];
            $saldo = (float) $r->saldo;
            match (true) {
                in_array($r->grp, ['70', '71', '72'], true) => $report[$key]['cogs'] += $saldo,
                $r->grp[0] === '7' => $report[$key]['revenue'] -= $saldo,
                default => $report[$key]['expenses'] += $saldo,
            };
        }
        $result = fn (array $r) => ['revenue' => round($r['revenue'], 2), 'cogs' => round($r['cogs'], 2), 'expenses' => round($r['expenses'], 2),
            'result' => round($r['revenue'] - $r['cogs'] - $r['expenses'], 2)];

        return Inertia::render('Accounting/CostCenters/Index', [
            'filters' => ['from' => $from, 'to' => $to],
            'centers' => $centers->map(fn (CostCenter $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'is_active' => $c->is_active]
                + $result($report[$c->id] ?? ['revenue' => 0, 'cogs' => 0, 'expenses' => 0])),
            'unassigned' => $result($report[0] ?? ['revenue' => 0, 'cogs' => 0, 'expenses' => 0]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $this->validated($request);
        CostCenter::create($v + ['user_id' => $request->user()->id]);

        return back()->with('success', __('cost_centers.saved'));
    }

    public function update(Request $request, CostCenter $costCenter): RedirectResponse
    {
        abort_unless($costCenter->user_id === $request->user()->id, 403);
        $costCenter->update($this->validated($request, $costCenter->id));

        return back()->with('success', __('cost_centers.saved'));
    }

    public function destroy(Request $request, CostCenter $costCenter): RedirectResponse
    {
        abort_unless($costCenter->user_id === $request->user()->id, 403);
        // Документите остануваат, само без место на трошок (nullOnDelete); книжењето се прави одново
        $costCenter->delete();
        $request->user()->agency?->forceFill(['posted_at' => null])->saveQuietly();

        return back()->with('success', __('cost_centers.deleted'));
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $userId = $request->user()->id;

        return $request->validate([
            'code' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::unique('cost_centers')->where('user_id', $userId)->ignore($ignore)],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
    }
}
