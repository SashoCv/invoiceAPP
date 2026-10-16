<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashEntry;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\TravelOrder;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Патни налози: налог за службено патување, аконтација од благајна, пресметка (дневници, км со
 * сопствено возило, сметки за сместување и превоз), исплата или враќање на разликата и книжење (440).
 */
class TravelOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $year = (int) $request->get('year', now()->year);
        $agency = $user->agency;

        return Inertia::render('Accounting/Travel/Index', [
            'year' => $year,
            'orders' => TravelOrder::where('user_id', $user->id)->whereYear('date', $year)->with(['employee:id,name', 'costCenter:id,code,name', 'cashEntries:id,travel_order_id,number,type,amount,category'])
                ->orderByDesc('date')->orderByDesc('id')->get()
                ->map(fn (TravelOrder $o) => $o->toArray() + [
                    'traveller' => $o->traveller(), 'per_diems' => $o->perDiems(), 'per_diem_amount' => $o->perDiemAmount(),
                    'km_amount' => $o->kmAmount(), 'total' => $o->total(), 'balance' => $o->balance(),
                ]),
            'employees' => Employee::where('user_id', $user->id)->whereNull('end_date')->orderBy('name')->get(['id', 'name', 'position', 'cost_center_id']),
            'costCenters' => CostCenter::where('user_id', $user->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'settings' => ['per_diem' => $agency?->travel_per_diem, 'km_rate' => $agency?->travel_km_rate],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $this->validated($request);
        $year = Carbon::parse($v['date'])->year;
        $count = TravelOrder::where('user_id', $user->id)->whereYear('date', $year)->count();
        TravelOrder::create($v + ['user_id' => $user->id, 'number' => 'ПН-' . ($count + 1) . "/{$year}"]);

        return back()->with('success', __('travel.saved'));
    }

    public function update(Request $request, TravelOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        if ($order->status === 'settled' && $this->locked($request, $order)) {
            return back()->with('error', __('books.period_locked', ['date' => $request->user()->agency->locked_until->format('d.m.Y')]));
        }
        $order->update($this->validated($request));

        return back()->with('success', __('travel.saved'));
    }

    public function destroy(Request $request, TravelOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        if ($order->status === 'settled' || $order->cashEntries()->exists()) {
            return back()->with('error', __('travel.delete_blocked'));
        }
        $order->delete();

        return back()->with('success', __('travel.deleted'));
    }

    /** Пресметка на патниот налог: се книжи на датумот на пресметката */
    public function settle(Request $request, TravelOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $v = $request->validate(['settled_at' => ['nullable', 'date'], 'undo' => ['boolean']]);
        if (!empty($v['undo'])) {
            if ($this->locked($request, $order)) {
                return back()->with('error', __('books.period_locked', ['date' => $request->user()->agency->locked_until->format('d.m.Y')]));
            }
            $order->update(['status' => 'draft', 'settled_at' => null]);

            return back()->with('success', __('travel.reopened'));
        }
        if (!$order->return_at) {
            return back()->with('error', __('travel.return_required'));
        }
        $order->update(['status' => 'settled', 'settled_at' => $v['settled_at'] ?? $order->return_at->toDateString()]);

        return back()->with('success', __('travel.settled'));
    }

    /**
     * Благајна: исплата на аконтацијата (исплатница, 143), или по пресметката исплата на разликата
     * на патникот (исплатница, 241) / враќање на неискористената аконтација (уплатница, 143).
     */
    public function cash(Request $request, TravelOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $v = $request->validate(['kind' => ['required', 'in:advance,settlement'], 'date' => ['required', 'date']]);
        $locked = $request->user()->agency?->locked_until;
        if ($locked && $v['date'] <= $locked->toDateString()) {
            return back()->with('error', __('books.period_locked', ['date' => $locked->format('d.m.Y')]));
        }

        if ($v['kind'] === 'advance') {
            if ($order->advance < 0.01 || $order->cashEntries()->where('category', 'advance')->where('type', 'out')->exists()) {
                return back()->with('error', __('travel.advance_exists'));
            }
            $this->cashEntry($order, 'out', $v['date'], $order->advance, 'advance', 'Аконтација за службен пат по ' . $order->number);
        } else {
            if ($order->status !== 'settled') {
                return back()->with('error', __('travel.settle_first'));
            }
            $balance = $order->balance();
            if (abs($balance) < 0.01 || $order->cashEntries()->whereIn('category', ['travel'])->exists() || $order->cashEntries()->where('type', 'in')->exists()) {
                return back()->with('error', __('travel.nothing_to_settle'));
            }
            $balance > 0
                ? $this->cashEntry($order, 'out', $v['date'], $balance, 'travel', 'Доплата по патен налог ' . $order->number)
                : $this->cashEntry($order, 'in', $v['date'], -$balance, 'advance', 'Враќање на неискористена аконтација по ' . $order->number);
        }

        return back()->with('success', __('cash.saved'));
    }

    /** Патен налог и пресметка (PDF) */
    public function pdf(Request $request, TravelOrder $order, PdfService $pdf): BinaryFileResponse
    {
        $this->own($request, $order);
        $file = $pdf->generateViewPdf('pdf.travel-order', [
            'order' => $order->load(['employee', 'costCenter']),
            'agency' => $request->user()->agency,
            'perDiems' => $order->perDiems(),
            'perDiemAmount' => $order->perDiemAmount(),
            'kmAmount' => $order->kmAmount(),
            'total' => $order->total(),
            'balance' => $order->balance(),
        ], 'travel-order');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }

    /** Стандардни износи за нови налози: дневница во земјата и надомест по км */
    public function settings(Request $request): RedirectResponse
    {
        $v = $request->validate(['travel_per_diem' => ['nullable', 'numeric', 'min:0'], 'travel_km_rate' => ['nullable', 'numeric', 'min:0']]);
        $request->user()->agency->update($v);

        return back()->with('success', __('travel.settings_saved'));
    }

    private function validated(Request $request): array
    {
        $user = $request->user();
        $v = $request->validate([
            'date' => ['required', 'date'],
            'employee_id' => ['nullable', 'integer'],
            'person' => ['required_without:employee_id', 'nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'country' => ['required', 'string', 'size:2'],
            'purpose' => ['required', 'string', 'max:255'],
            'transport' => ['required', 'in:' . implode(',', TravelOrder::TRANSPORTS)],
            'vehicle' => ['nullable', 'string', 'max:255'],
            'departure_at' => ['required', 'date'],
            'return_at' => ['nullable', 'date', 'after:departure_at'],
            'per_diem_rate' => ['nullable', 'numeric', 'min:0'],
            'per_diem_currency' => ['required', 'in:MKD,EUR,USD'],
            'per_diem_count' => ['nullable', 'numeric', 'min:0'],
            'per_diem_reduction' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'km' => ['nullable', 'numeric', 'min:0'],
            'km_rate' => ['nullable', 'numeric', 'min:0'],
            'accommodation' => ['nullable', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'other_costs' => ['nullable', 'numeric', 'min:0'],
            'advance' => ['nullable', 'numeric', 'min:0'],
            'report' => ['nullable', 'string'],
            'cost_center_id' => ['nullable', 'integer'],
        ]);
        $v['employee_id'] = !empty($v['employee_id']) && Employee::where('user_id', $user->id)->whereKey($v['employee_id'])->exists() ? (int) $v['employee_id'] : null;
        $v['cost_center_id'] = !empty($v['cost_center_id']) && CostCenter::where('user_id', $user->id)->whereKey($v['cost_center_id'])->exists() ? (int) $v['cost_center_id'] : null;
        $v['country'] = strtoupper($v['country']);
        foreach (['per_diem_rate', 'per_diem_reduction', 'km', 'km_rate', 'accommodation', 'transport_cost', 'other_costs', 'advance'] as $k) {
            $v[$k] = (float) ($v[$k] ?? 0);
        }
        $v['per_diem_count'] = ($v['per_diem_count'] ?? '') === '' ? null : (float) $v['per_diem_count'];

        return $v;
    }

    private function cashEntry(TravelOrder $order, string $type, string $date, float $amount, string $category, string $description): void
    {
        $year = Carbon::parse($date)->year;
        $count = CashEntry::where('user_id', $order->user_id)->where('type', $type)->whereYear('date', $year)->count();
        CashEntry::create([
            'user_id' => $order->user_id, 'number' => ($type === 'in' ? 'У-' : 'И-') . ($count + 1) . "/{$year}", 'type' => $type, 'date' => $date,
            'amount' => round($amount, 2), 'person' => $order->traveller(), 'description' => $description, 'category' => $category, 'travel_order_id' => $order->id,
        ]);
    }

    private function own(Request $request, TravelOrder $order): void
    {
        abort_unless($order->user_id === $request->user()->id, 403);
    }

    private function locked(Request $request, TravelOrder $order): bool
    {
        $locked = $request->user()->agency?->locked_until;

        return $locked && $order->settled_at && $order->settled_at->lte($locked);
    }
}
