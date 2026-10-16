<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CashEntry;
use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Services\Accounting\PaymentService;
use App\Services\CurrencyConverter;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Благајна: уплатници и исплатници, благајнички дневник со дневно салдо, благајнички максимум
 * и предупредувања за лимитите за плаќање во готово (Закон за платежни услуги и платни системи):
 *  - плаќање / наплата во готово до 2.000 € по трансакција;
 *  - правно лице плаќа во готово до 6.000 ден. поединечно и 60.000 ден. месечно.
 */
class CashController extends Controller
{
    public const CASH_LIMIT_EUR = 2000;
    public const LEGAL_SINGLE = 6000;
    public const LEGAL_MONTHLY = 60000;

    public function __construct(private PaymentService $payments)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $from = $request->get('from', now()->startOfMonth()->toDateString());
        $to = $request->get('to', now()->toDateString());

        $opening = (float) CashEntry::where('user_id', $user->id)->where('date', '<', $from)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END), 0) s")->value('s');

        $balance = $opening;
        $entries = CashEntry::where('user_id', $user->id)->whereBetween('date', [$from, $to])->with(['client:id,name,company', 'allocations.document'])
            ->orderBy('date')->orderBy('id')->get()
            ->map(function (CashEntry $e) use (&$balance) {
                $balance += $e->type === 'in' ? $e->amount : -$e->amount;
                return [
                    'id' => $e->id, 'number' => $e->number, 'type' => $e->type, 'date' => $e->date->toDateString(), 'amount' => $e->amount,
                    'partner' => $e->client?->company ?: $e->client?->name ?: $e->person, 'description' => $e->description, 'category' => $e->category,
                    'balance' => round($balance, 2),
                    'documents' => $e->allocations->map(fn ($a) => $a->document instanceof Invoice ? $a->document->invoice_number : ($a->document?->invoice_number ?? ''))->filter()->values(),
                ];
            });

        $max = (float) ($user->agency?->cash_max ?? 0);
        $daysOverMax = $entries->groupBy('date')->map(fn ($g) => $g->last()['balance'])->filter(fn ($b) => $max > 0 && $b > $max);

        return Inertia::render('Accounting/Cash/Index', [
            'filters' => ['from' => $from, 'to' => $to],
            'opening' => round($opening, 2),
            'closing' => round($balance, 2),
            'entries' => $entries,
            'cashMax' => $max ?: null,
            'daysOverMax' => $daysOverMax,
            'limits' => ['eur' => self::CASH_LIMIT_EUR, 'mkd' => round(self::CASH_LIMIT_EUR * ((new CurrencyConverter())->getRate('EUR') ?? 61.5)), 'single' => self::LEGAL_SINGLE, 'monthly' => self::LEGAL_MONTHLY],
            'monthOut' => (float) CashEntry::where('user_id', $user->id)->where('type', 'out')->whereNotNull('client_id')
                ->whereBetween('date', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
            'partners' => $user->clients()->orderBy('company')->orderBy('name')->get(['id', 'name', 'company', 'partner_type', 'kind'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->company ?: $c->name, 'type' => $c->partner_type, 'kind' => $c->kind]),
            'openInvoices' => $this->payments->openItems($user, 'customers')->map(fn ($d) => ['id' => $d['id'], 'number' => $d['number'], 'partner_id' => $d['partner_id'], 'open' => $d['open']])->values(),
            'openIncoming' => $this->payments->openItems($user, 'suppliers')->map(fn ($d) => ['id' => $d['id'], 'number' => $d['number'], 'partner_id' => $d['partner_id'], 'open' => $d['open']])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'type' => ['required', 'in:in,out'],
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'client_id' => ['nullable', 'integer'],
            'person' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'in:sales,bank_deposit,bank_withdrawal,expense,advance,travel,salary,owner,other'],
            'document_id' => ['nullable', 'integer'],
        ]);
        $locked = $user->agency?->locked_until;
        if ($locked && $v['date'] <= $locked->toDateString()) {
            return back()->with('error', __('books.period_locked', ['date' => $locked->format('d.m.Y')]));
        }

        DB::transaction(function () use ($user, $v) {
            $year = Carbon::parse($v['date'])->year;
            $prefix = $v['type'] === 'in' ? 'У' : 'И';
            $count = CashEntry::where('user_id', $user->id)->where('type', $v['type'])->whereYear('date', $year)->count();
            $entry = CashEntry::create([
                'user_id' => $user->id, 'number' => "{$prefix}-" . ($count + 1) . "/{$year}", 'type' => $v['type'], 'date' => $v['date'],
                'amount' => $v['amount'], 'client_id' => !empty($v['client_id']) && $user->clients()->whereKey($v['client_id'])->exists() ? $v['client_id'] : null,
                'person' => $v['person'] ?? null, 'description' => $v['description'], 'category' => $v['category'] ?? null,
            ]);

            // Наплата / плаќање на фактура во готово
            if (!empty($v['document_id'])) {
                $doc = $v['type'] === 'in'
                    ? Invoice::where('user_id', $user->id)->find($v['document_id'])
                    : IncomingInvoice::where('user_id', $user->id)->find($v['document_id']);
                if ($doc && ($amount = min((float) $v['amount'], $this->payments->openAmount($doc))) > 0) {
                    $this->payments->allocate($user->id, $doc, $amount, $v['date'], $entry);
                }
            }
        });

        return back()->with('success', __('cash.saved'));
    }

    public function destroy(Request $request, CashEntry $entry): RedirectResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 403);
        $locked = $request->user()->agency?->locked_until;
        abort_if($locked && $entry->date->lte($locked), 422, __('books.period_locked', ['date' => $locked?->format('d.m.Y')]));
        $this->payments->removeForSource($entry);
        $entry->delete();

        return back()->with('success', __('cash.deleted'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $v = $request->validate(['cash_max' => ['nullable', 'numeric', 'min:0']]);
        $request->user()->agency->update(['cash_max' => $v['cash_max'] ?? null]);

        return back()->with('success', __('cash.settings_saved'));
    }

    /** Уплатница / исплатница (PDF) */
    public function slip(Request $request, CashEntry $entry, PdfService $pdf): BinaryFileResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 403);
        $file = $pdf->generateViewPdf('pdf.cash-slip', ['entry' => $entry->load('client'), 'agency' => $request->user()->agency], 'cash');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }

    /** Благајнички дневник за период (PDF) */
    public function journal(Request $request, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $from = $request->get('from', now()->startOfMonth()->toDateString());
        $to = $request->get('to', now()->toDateString());
        $opening = (float) CashEntry::where('user_id', $user->id)->where('date', '<', $from)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END), 0) s")->value('s');

        $file = $pdf->generateViewPdf('pdf.cash-journal', [
            'agency' => $user->agency,
            'from' => Carbon::parse($from)->format('d.m.Y'),
            'to' => Carbon::parse($to)->format('d.m.Y'),
            'opening' => $opening,
            'entries' => CashEntry::where('user_id', $user->id)->whereBetween('date', [$from, $to])->with('client')->orderBy('date')->orderBy('id')->get(),
        ], 'cash-journal');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }
}
