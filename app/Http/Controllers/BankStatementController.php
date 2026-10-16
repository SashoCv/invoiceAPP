<?php

namespace App\Http\Controllers;

use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\PddCalculation;
use App\Services\Accounting\PaymentService;
use App\Services\Bank\StatementImporter;
use App\Services\Bank\StatementParser;
use App\Services\Bank\TransactionMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Изводи: увоз од фајл (camt.053 / MT940 / CSV) или API, автоматско поврзување на ставките
 * со фактури, влезни фактури и е-ПДД, потврда на предлозите и рачна распределба.
 */
class BankStatementController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('subscribed', except: ['index', 'show'])];
    }

    public function __construct(private PaymentService $payments)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('BankStatements/Index', [
            'statements' => BankStatement::where('user_id', $user->id)->with('bankAccount:id,bank_name,account_number,currency')
                ->withCount(['transactions', 'transactions as open_count' => fn ($q) => $q->whereIn('match_status', ['unmatched', 'suggested'])])
                ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'bankAccounts' => $user->bankAccounts()->get(['id', 'bank_name', 'account_number', 'currency']),
        ]);
    }

    public function import(Request $request, StatementParser $parser, StatementImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'bank_account_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $account = $request->filled('bank_account_id') ? $user->bankAccounts()->find($request->bank_account_id) : null;
        $file = $request->file('file');

        try {
            $parsed = $parser->parse(file_get_contents($file->getRealPath()), $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return back()->with('error', __('bank.import_failed', ['error' => $e->getMessage()]));
        }
        if (empty($parsed['transactions'])) {
            return back()->with('error', __('bank.import_empty'));
        }

        // The account from the file, when the user did not choose one
        if (!$account && $parsed['account']) {
            $digits = preg_replace('/\D/', '', $parsed['account']);
            $account = $user->bankAccounts()->get()->first(fn ($a) => preg_replace('/\D/', '', $a->account_number) === $digits || preg_replace('/\D/', '', (string) $a->iban) === $digits);
        }

        $r = $importer->import($user, $account, $parsed, 'file', $file->getClientOriginalName());

        return redirect("/bank-statements/{$r['statement']->id}")->with('success', __('bank.imported', [
            'count' => $r['imported'], 'matched' => $r['matched'], 'suggested' => $r['suggested'], 'duplicates' => $r['duplicates'],
        ]));
    }

    public function show(Request $request, BankStatement $bankStatement): Response
    {
        $this->own($request, $bankStatement);
        $bankStatement->load(['bankAccount:id,bank_name,account_number,currency']);

        $transactions = $bankStatement->transactions()->with(['client:id,name,company', 'allocations.document'])->orderBy('date')->orderBy('id')->get()
            ->map(fn (BankTransaction $t) => [
                'id' => $t->id,
                'date' => $t->date->toDateString(),
                'type' => $t->type,
                'amount' => (float) $t->amount,
                'currency' => $t->currency,
                'counterparty' => $t->counterparty_name ?: ($t->client?->company ?: $t->client?->name),
                'counterparty_account' => $t->counterparty_account,
                'reference' => $t->payment_reference ?: $t->reference,
                'purpose' => $t->description,
                'client_id' => $t->client_id,
                'match_status' => $t->match_status,
                'category' => $t->category,
                'suggestion' => $t->match_suggestion,
                'allocated' => round($t->allocations->sum('amount'), 2),
                'allocations' => $t->allocations->map(fn (PaymentAllocation $a) => [
                    'id' => $a->id,
                    'amount' => $a->amount,
                    'label' => $this->docLabel($a->document),
                    'url' => $this->docUrl($a->document),
                ]),
            ]);

        return Inertia::render('BankStatements/Show', [
            'statement' => $bankStatement->only(['id', 'number', 'date', 'currency', 'opening_balance', 'closing_balance', 'total_in', 'total_out', 'source', 'file_name']) + [
                'bank_account' => $bankStatement->bankAccount,
                'difference' => $bankStatement->balanceDifference(),
            ],
            'transactions' => $transactions,
            'partners' => $request->user()->clients()->orderBy('company')->orderBy('name')->get(['id', 'name', 'company', 'partner_type'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->company ?: $c->name, 'type' => $c->partner_type]),
        ]);
    }

    /** Open documents of a partner for allocating a transaction (JSON for the dialog) */
    public function openDocuments(Request $request, BankTransaction $transaction)
    {
        $this->own($request, $transaction);
        $partnerId = (int) $request->get('partner_id', $transaction->client_id);
        $side = $transaction->type === 'income' ? 'customers' : 'suppliers';
        $docs = $this->payments->openForPartner($request->user(), $side, $partnerId ?: null)->values();

        // Outgoing: е-ПДД пресметки that are not paid yet
        if ($transaction->type === 'expense') {
            $pdd = PddCalculation::where('user_id', $request->user()->id)->whereIn('status', ['accepted', 'submitted', 'draft'])->get()
                ->map(fn ($c) => ['id' => $c->id, 'type' => 'pdd_calculation', 'number' => 'е-ПДД ' . $c->number, 'date' => $c->payment_date->toDateString(),
                    'open' => $this->payments->openAmount($c), 'partner' => 'УЈП', 'due_date' => null]);
            $docs = $docs->concat($pdd)->values();
        }

        return response()->json($docs);
    }

    /** Рачна распределба: [{type, id, amount}] */
    public function allocate(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        $validated = $request->validate([
            'partner_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.type' => ['required', 'in:invoice,incoming_invoice,pdd_calculation'],
            'items.*.id' => ['required', 'integer'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $left = (float) $transaction->amount - (float) $transaction->allocations()->sum('amount');
        if (array_sum(array_column($validated['items'], 'amount')) > $left + PaymentService::TOLERANCE) {
            return back()->with('error', __('bank.allocate_too_much', ['amount' => number_format($left, 2, ',', '.')]));
        }

        foreach ($validated['items'] as $item) {
            $model = match ($item['type']) {
                'invoice' => Invoice::class,
                'incoming_invoice' => IncomingInvoice::class,
                'pdd_calculation' => PddCalculation::class,
            };
            $doc = $model::where('user_id', $request->user()->id)->findOrFail($item['id']);
            $this->payments->allocate($request->user()->id, $doc, (float) $item['amount'], $transaction->date, $transaction);
        }

        $transaction->update([
            'match_status' => 'matched',
            'match_suggestion' => null,
            'client_id' => $validated['partner_id'] ?? $transaction->client_id,
        ]);

        return back()->with('success', __('bank.allocated'));
    }

    /** Потврди го предлогот: распредели по редослед на документите */
    public function confirm(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        $docs = $transaction->match_suggestion['documents'] ?? [];
        $left = (float) $transaction->amount - (float) $transaction->allocations()->sum('amount');
        foreach ($docs as $d) {
            if ($left <= 0.005) {
                break;
            }
            $model = $d['type'] === 'invoice' ? Invoice::class : IncomingInvoice::class;
            $doc = $model::where('user_id', $request->user()->id)->find($d['id']);
            if ($doc && ($part = min($left, $this->payments->openAmount($doc))) > 0.005) {
                $this->payments->allocate($request->user()->id, $doc, $part, $transaction->date, $transaction);
                $left -= $part;
            }
        }
        $transaction->update(['match_status' => 'matched', 'match_suggestion' => $left > PaymentService::TOLERANCE ? ['unallocated' => round($left, 2)] : null]);

        return back()->with('success', __('bank.allocated'));
    }

    public function unallocate(Request $request, PaymentAllocation $allocation): RedirectResponse
    {
        $this->own($request, $allocation);
        $tx = $allocation->source;
        $this->payments->remove($allocation);
        if ($tx instanceof BankTransaction && !$tx->allocations()->exists() && !$tx->category) {
            $tx->update(['match_status' => 'unmatched']);
        }

        return back()->with('success', __('bank.unallocated'));
    }

    public function setStatus(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        $validated = $request->validate([
            'match_status' => ['required', 'in:ignored,unmatched,matched'],
            'category' => ['nullable', 'in:card_settlement,expense,bank_fee,tax,salary,payroll,travel,transfer,loan,owner,other'],
        ]);
        $transaction->update($validated);

        return back();
    }

    public function rematch(Request $request, BankStatement $bankStatement, TransactionMatcher $matcher): RedirectResponse
    {
        $this->own($request, $bankStatement);
        foreach ($bankStatement->transactions()->whereIn('match_status', ['unmatched', 'suggested'])->get() as $tx) {
            $tx->match_status = 'unmatched';
            $matcher->match($tx);
        }

        return back()->with('success', __('bank.rematched'));
    }

    public function update(Request $request, BankStatement $bankStatement): RedirectResponse
    {
        $this->own($request, $bankStatement);
        $bankStatement->update($request->validate([
            'number' => ['nullable', 'string', 'max:30'],
            'opening_balance' => ['nullable', 'numeric'],
            'closing_balance' => ['nullable', 'numeric'],
        ]));

        return back()->with('success', __('bank.statement_saved'));
    }

    public function destroy(Request $request, BankStatement $bankStatement): RedirectResponse
    {
        $this->own($request, $bankStatement);
        abort_if($bankStatement->source === 'manual', 422);
        foreach ($bankStatement->transactions as $tx) {
            $this->payments->removeForSource($tx);
            $tx->delete();
        }
        $bankStatement->delete();

        return redirect('/bank-statements')->with('success', __('bank.statement_deleted'));
    }

    private function docLabel($doc): string
    {
        return match (true) {
            $doc instanceof Invoice => __('bank.doc_invoice', ['number' => $doc->invoice_number]),
            $doc instanceof IncomingInvoice => __('bank.doc_incoming', ['number' => $doc->invoice_number ?: $doc->supplier_name]),
            $doc instanceof PddCalculation => 'е-ПДД ' . $doc->number,
            default => '—',
        };
    }

    private function docUrl($doc): ?string
    {
        return match (true) {
            $doc instanceof Invoice => "/invoices/{$doc->id}",
            $doc instanceof PddCalculation => "/accounting/payroll/calculations/{$doc->id}",
            $doc instanceof IncomingInvoice => '/expenses?tab=incoming',
            default => null,
        };
    }

    private function own(Request $request, $model): void
    {
        abort_unless($model->user_id === $request->user()->id, 403);
    }
}
