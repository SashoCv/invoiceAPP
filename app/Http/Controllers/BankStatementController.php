<?php

namespace App\Http\Controllers;

use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\IncomingInvoice;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\PddCalculation;
use App\Services\Accounting\PaymentService;
use App\Models\BankImportMapping;
use App\Services\Bank\AiStatementReader;
use App\Services\Bank\CsvNeedsMappingException;
use App\Services\Bank\StatementImporter;
use App\Services\Bank\StatementParser;
use App\Services\Bank\TransactionMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    /**
     * Step 1: read the file and show what would be imported — nothing is saved yet. The upload is
     * kept for an hour under a token, so the user can correct the CSV columns or ask the AI to
     * read it, then confirm with import().
     */
    public function preview(Request $request, StatementParser $parser, AiStatementReader $ai): JsonResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:10240'],
            'token' => ['nullable', 'string', 'size:40'],
            'bank_account_id' => ['nullable', 'integer'],
            'mapping' => ['nullable', 'array'],
            'use_ai' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();

        if ($request->hasFile('file')) {
            // Uploads that were never confirmed are not kept longer than a day
            foreach (Storage::disk('local')->files("statement-imports/{$user->id}") as $old) {
                if (Storage::disk('local')->lastModified($old) < now()->subDay()->getTimestamp()) {
                    Storage::disk('local')->delete($old);
                }
            }
            $token = Str::random(40);
            $file = $request->file('file');
            $upload = ['path' => $file->storeAs("statement-imports/{$user->id}", $token, 'local'), 'name' => $file->getClientOriginalName()];
        } else {
            $token = (string) $request->input('token');
            $upload = Cache::get($this->uploadKey($user->id, $token));
            abort_unless($upload, 410, __('bank.preview_expired'));
        }
        Cache::put($this->uploadKey($user->id, $token), $upload, now()->addHour());

        $path = Storage::disk('local')->path($upload['path']);
        $ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        $base = ['token' => $token, 'file_name' => $upload['name'], 'ai_available' => $ai->enabled()];

        try {
            if ($request->boolean('use_ai')) {
                $parsed = $ai->read($path, $upload['name']);
            } else {
                // PDF and images have no columns to read — only the AI can read them
                if (in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
                    return response()->json($base + ['error' => __('bank.needs_ai'), 'needs_ai' => true]);
                }
                $contents = in_array($ext, ['xlsx', 'xls', 'ods'], true) ? StatementParser::spreadsheetToCsv($path) : file_get_contents($path);
                $mapping = $request->input('mapping');
                // Column choice remembered for this bank's export (by its header row)
                $saved = fn (string $signature) => $mapping ? null
                    : BankImportMapping::where('user_id', $user->id)->where('signature', $signature)->first();
                try {
                    $parsed = $parser->parse($contents, $upload['name'], $mapping);
                    $remembered = ($parsed['csv'] ?? null) ? $saved($parsed['csv']['signature']) : null;
                } catch (CsvNeedsMappingException $e) {
                    $remembered = $saved($e->csv['signature']) ?? throw $e;
                }
                if ($remembered) {
                    $parsed = $parser->parse($contents, $upload['name'], $remembered->mapping);
                    $parsed['csv']['saved'] = true;
                }
            }
        } catch (CsvNeedsMappingException $e) {
            return response()->json($base + ['error' => $e->getMessage(), 'needs_ai' => false, 'csv' => $e->csv, 'csv_fields' => StatementParser::CSV_FIELDS]);
        } catch (\Throwable $e) {
            return response()->json($base + ['error' => $e->getMessage(), 'needs_ai' => true]);
        }

        $account = $this->resolveAccount($user, $request->input('bank_account_id'), $parsed['account'] ?? null);
        $transactions = array_map(fn ($t) => $t + [
            'duplicate' => StatementImporter::exists($user, $account, StatementImporter::externalId($account, $t), $t),
        ], $parsed['transactions']);
        Cache::put($this->parsedKey($user->id, $token), $parsed, now()->addHour());

        $in = round(array_sum(array_map(fn ($t) => $t['type'] === 'income' ? $t['amount'] : 0, $transactions)), 2);
        $out = round(array_sum(array_map(fn ($t) => $t['type'] === 'expense' ? $t['amount'] : 0, $transactions)), 2);
        $balanced = $parsed['opening'] !== null && $parsed['closing'] !== null
            ? abs(round($parsed['opening'] + $in - $out - $parsed['closing'], 2)) < 0.01 : null;

        return response()->json($base + [
            'error' => null,
            'format' => $parsed['format'] ?? null,
            'number' => $parsed['number'],
            'date' => $parsed['date'],
            'currency' => $parsed['currency'] ?? $account?->currency,
            'account' => $parsed['account'],
            'bank_account_id' => $account?->id,
            'opening' => $parsed['opening'],
            'closing' => $parsed['closing'],
            'total_in' => $in,
            'total_out' => $out,
            'balanced' => $balanced,
            'duplicates' => count(array_filter($transactions, fn ($t) => $t['duplicate'])),
            'transactions' => $transactions,
            'csv' => $parsed['csv'] ?? null,
            'csv_fields' => StatementParser::CSV_FIELDS,
        ]);
    }

    /** Step 2: save what the preview showed */
    public function import(Request $request, StatementImporter $importer): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'bank_account_id' => ['nullable', 'integer'],
            'save_mapping' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $upload = Cache::get($this->uploadKey($user->id, $validated['token']));
        $parsed = Cache::get($this->parsedKey($user->id, $validated['token']));
        if (!$upload || !$parsed) {
            return back()->with('error', __('bank.preview_expired'));
        }
        if (empty($parsed['transactions'])) {
            return back()->with('error', __('bank.import_empty'));
        }

        if ($request->boolean('save_mapping') && ($parsed['csv'] ?? null)) {
            BankImportMapping::updateOrCreate(
                ['user_id' => $user->id, 'signature' => $parsed['csv']['signature']],
                ['mapping' => $parsed['csv']['mapping']],
            );
        }

        $account = $this->resolveAccount($user, $validated['bank_account_id'] ?? null, $parsed['account'] ?? null);
        $source = ($parsed['format'] ?? null) === 'ai' ? 'ai' : 'file';
        try {
            $r = $importer->import($user, $account, $parsed, $source, $upload['name']);
        } catch (\App\Exceptions\PeriodLockedException $e) {
            return back()->with('error', __('bank.import_locked', ['message' => $e->getMessage()]));
        }
        // Договорите на дело веќе внесени пред изводот → е-ПДД пресметката се прави сама
        if ($user->hasAccounting() && !empty($r['statement'])) {
            app(\App\Services\Payroll\StatementPdd::class)->run($user, $r['statement']);
        }

        Storage::disk('local')->delete($upload['path']);
        Cache::forget($this->uploadKey($user->id, $validated['token']));
        Cache::forget($this->parsedKey($user->id, $validated['token']));

        return redirect("/bank-statements/{$r['statement']->id}")->with('success', __('bank.imported', [
            'count' => $r['imported'], 'matched' => $r['matched'], 'suggested' => $r['suggested'], 'duplicates' => $r['duplicates'],
        ]));
    }

    /** The chosen account, else the one whose number is in the file */
    private function resolveAccount($user, $accountId, ?string $fileAccount)
    {
        if ($accountId) {
            return $user->bankAccounts()->find($accountId);
        }
        if (!$fileAccount) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $fileAccount);

        return $digits === '' ? null : $user->bankAccounts()->get()
            ->first(fn ($a) => preg_replace('/\D/', '', $a->account_number) === $digits || preg_replace('/\D/', '', (string) $a->iban) === $digits);
    }

    private function uploadKey(int $userId, string $token): string
    {
        return "statement-import:{$userId}:{$token}:upload";
    }

    private function parsedKey(int $userId, string $token): string
    {
        return "statement-import:{$userId}:{$token}:parsed";
    }

    public function show(Request $request, BankStatement $bankStatement): Response
    {
        $this->own($request, $bankStatement);
        $bankStatement->load(['bankAccount:id,bank_name,account_number,currency']);

        $suggestions = $request->user()->hasAccounting()
            ? app(\App\Services\Payroll\ContractSuggestions::class)->forStatement($request->user(), $bankStatement) : [];
        // Исплата по е-ПДД ↔ данокот до Трезор за истото лице: двете ставки се знаат дека се платени
        $pairs = [];
        foreach ($suggestions as $g) {
            foreach ($g['people'] as $p) {
                $info = ['tax' => $p['tax_paid'], 'net' => $p['net'], 'name' => $p['name'], 'contract' => (bool) $p['contract_id']];
                if ($p['tax_transaction_id'] || $p['contract_id']) {
                    $pairs[$p['transaction_id']] = $info;
                }
                if ($p['tax_transaction_id']) {
                    $pairs[$p['tax_transaction_id']] = $info;
                }
            }
        }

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
                // Што недостасува (фактура, сметка, е-ПДД…) — null кога ставката е покриена
                'check' => \App\Services\Bank\DocumentCheck::for($t, (float) $t->allocations->sum('amount'), $pairs[$t->id] ?? null),
                'document' => $t->document_path ? ['name' => $t->document_name, 'url' => "/bank-transactions/{$t->id}/document"] : null,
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
            // Исплати по договор на дело (ист 22-цифрен број на е-ПДД) без пресметка во програмата
            // Во картичката само лицата за кои уште нема договор
            'contractSuggestions' => collect($suggestions)
                ->map(fn ($g) => ['people' => array_values(array_filter($g['people'], fn ($p) => !$p['contract_id']))] + $g)
                ->filter(fn ($g) => $g['people'] !== [])->values()->all(),
            'incomeTypes' => $request->user()->hasAccounting()
                ? \App\Models\IncomeType::orderBy('code')->get(['code', 'name', 'tax_rate', 'normalized_costs'])->unique('code')->values() : [],
        ]);
    }

    /** Open documents of a partner for allocating a transaction (JSON for the dialog) */
    public function openDocuments(Request $request, BankTransaction $transaction)
    {
        $this->own($request, $transaction);
        $partnerId = (int) $request->get('partner_id', $transaction->client_id);
        $side = $transaction->type === 'income' ? 'customers' : 'suppliers';
        // Само документи во валутата на ставката: евра од девизна сметка затвораат фактура во евра
        $currency = $transaction->currency ?: 'MKD';
        $docs = $this->payments->openForPartner($request->user(), $side, $partnerId ?: null)
            ->filter(fn ($d) => ($d['currency'] ?? 'MKD') === $currency)->values();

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

    /** Документ кон ставката: фискална сметка, фактура или друг доказ за плаќањето (PDF / слика) */
    public function uploadDocument(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        $v = $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic,webp', 'max:10240']], [
            'file.mimes' => __('bank.document_type_invalid'),
        ]);
        if ($transaction->document_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($transaction->document_path);
        }
        $file = $v['file'];
        $path = $file->store("bank-documents/{$transaction->user_id}", 'local');
        $transaction->forceFill([
            'document_path' => $path,
            'document_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'document_uploaded_at' => now(),
        ])->save();

        return back()->with('success', __('bank.document_uploaded'));
    }

    public function document(Request $request, BankTransaction $transaction)
    {
        $this->own($request, $transaction);
        abort_unless($transaction->document_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($transaction->document_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($transaction->document_path, $transaction->document_name);
    }

    public function removeDocument(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        if ($transaction->document_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($transaction->document_path);
        }
        $transaction->forceFill(['document_path' => null, 'document_name' => null, 'document_uploaded_at' => null])->save();

        return back()->with('success', __('bank.document_removed'));
    }

    public function setStatus(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $this->own($request, $transaction);
        $validated = $request->validate([
            'match_status' => ['required', 'in:ignored,unmatched,matched'],
            'category' => ['nullable', 'in:card_settlement,card_purchase,expense,bank_fee,vat,payroll_taxes,profit_tax,tax,salary,payroll,travel,transfer,loan,owner,other'],
        ]);
        $transaction->update($validated);

        return back();
    }

    /** е-ПДД пресметки од изводот за веќе креираните договори на дело */
    public function pddFromStatement(Request $request, BankStatement $bankStatement): RedirectResponse
    {
        $this->own($request, $bankStatement);
        $made = app(\App\Services\Payroll\StatementPdd::class)->run($request->user(), $bankStatement);

        return back()->with($made ? 'success' : 'error', $made ? __('bank.pdd_created', ['count' => $made]) : __('bank.pdd_none'));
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
