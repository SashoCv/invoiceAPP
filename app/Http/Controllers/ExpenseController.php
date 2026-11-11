<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\IncomingInvoice;
use App\Models\RecurringExpense;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'store', 'update', 'destroy',
                'storeCategory', 'updateCategory', 'destroyCategory',
                'storeRecurring', 'updateRecurring', 'destroyRecurring', 'toggleRecurring',
                'storeIncoming', 'updateIncoming', 'destroyIncoming', 'toggleIncomingStatus',
            ]),
        ];
    }

    public function index(Request $request): Response
    {
        $month = $request->get('month', now()->format('Y-m'));
        $tab = $request->get('tab', 'monthly');
        $startOfMonth = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $expenses = $request->user()->expenses()
            ->with('category')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->orderBy('date', 'desc')
            ->get();

        $recurringExpenses = $request->user()->recurringExpenses()
            ->with('category')
            ->orderBy('name')
            ->get();

        $categories = $request->user()->expenseCategories()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $monthlyTotal = $expenses->sum('amount');

        // Spending per category for a selectable period (defaults to the selected month).
        $catFrom = $request->get('cat_from', $startOfMonth->toDateString());
        $catTo = $request->get('cat_to', $endOfMonth->toDateString());

        $categorySpendingRows = $request->user()->expenses()
            ->whereBetween('date', [$catFrom, $catTo])
            ->selectRaw('category_id, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('category_id')
            ->get();

        $categorySpending = [];
        $uncategorizedSpending = ['total' => 0.0, 'count' => 0];
        foreach ($categorySpendingRows as $row) {
            if ($row->category_id === null) {
                $uncategorizedSpending = ['total' => (float) $row->total, 'count' => (int) $row->count];
            } else {
                $categorySpending[$row->category_id] = ['total' => (float) $row->total, 'count' => (int) $row->count];
            }
        }
        $categoryPeriodTotal = (float) $categorySpendingRows->sum('total');

        $incomingInvoices = $request->user()->incomingInvoices()
            ->with(['client', 'items'])
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->orderBy('date', 'desc')
            ->get();

        $spendingAnalysis = DB::table('incoming_invoice_items')
            ->join('incoming_invoices', 'incoming_invoices.id', '=', 'incoming_invoice_items.incoming_invoice_id')
            ->where('incoming_invoices.user_id', $request->user()->id)
            ->whereBetween('incoming_invoices.date', [$startOfMonth, $endOfMonth])
            ->selectRaw('LOWER(incoming_invoice_items.description) as description, SUM(incoming_invoice_items.total) as total_amount, COUNT(*) as count')
            ->groupByRaw('LOWER(incoming_invoice_items.description)')
            ->orderByDesc('total_amount')
            ->get();

        $unpaidIncomingTotal = $request->user()->incomingInvoices()
            ->where('status', 'unpaid')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $paidIncomingTotal = $request->user()->incomingInvoices()
            ->where('status', 'paid')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $clients = $request->user()->clients()
            ->orderBy('name')
            ->get(['id', 'name', 'company']);

        return Inertia::render('Expenses/Index', [
            'costCenters' => \App\Models\CostCenter::where('user_id', $request->user()->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'expenses' => $expenses,
            'recurringExpenses' => $recurringExpenses,
            'categories' => $categories,
            // Конта за трошоци од контниот план (40, 41, 44) и предлогот по името на категоријата
            'expenseAccounts' => collect(json_decode(file_get_contents(database_path('data/chart_of_accounts_mk.json')), true)['accounts'])
                ->filter(fn ($a) => strlen($a['code']) === 3 && in_array(substr($a['code'], 0, 2), \App\Models\ExpenseCategory::ACCOUNT_GROUPS, true) && $a['code'] !== '409')
                ->map(fn ($a) => ['code' => $a['code'], 'name' => $a['name']])->values(),
            'categoryAccounts' => $request->user()->expenseCategories()->get()->mapWithKeys(fn ($c) => [$c->id => ['code' => $c->accountCode(), 'guessed' => !$c->account_code]]),
            'incomingInvoices' => $incomingInvoices,
            'clients' => $clients,
            'unpaidIncomingTotal' => (float) $unpaidIncomingTotal,
            'paidIncomingTotal' => (float) $paidIncomingTotal,
            'spendingAnalysis' => $spendingAnalysis,
            'categorySpending' => $categorySpending,
            'uncategorizedSpending' => $uncategorizedSpending,
            'categoryPeriodTotal' => $categoryPeriodTotal,
            'catFrom' => $catFrom,
            'catTo' => $catTo,
            'month' => $month,
            'tab' => $tab,
            'monthlyTotal' => (float) $monthlyTotal,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'category_id' => ['nullable', 'exists:expense_categories,id'],
            'cost_center_id' => ['nullable', 'integer'],
        ]);
        $validated['cost_center_id'] = $this->costCenterId($request, $validated['cost_center_id'] ?? null);

        $request->user()->expenses()->create($validated);

        $month = Carbon::parse($validated['date'])->format('Y-m');

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'monthly'])
            ->with('success', __('toast.expense_created'));
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('update', $expense);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'category_id' => ['nullable', 'exists:expense_categories,id'],
            'cost_center_id' => ['nullable', 'integer'],
        ]);
        $validated['cost_center_id'] = $this->costCenterId($request, $validated['cost_center_id'] ?? null);

        $expense->update($validated);

        $month = Carbon::parse($validated['date'])->format('Y-m');

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'monthly'])
            ->with('success', __('toast.expense_updated'));
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('delete', $expense);

        $month = $expense->date->format('Y-m');
        $expense->delete();

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'monthly'])
            ->with('success', __('toast.expense_deleted'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:7'],
            'account_code' => ['nullable', 'string', 'regex:/^4[014]\d$/'],
        ]);

        $request->user()->expenseCategories()->create($validated);

        return redirect()->route('expenses.index', ['tab' => 'categories'])
            ->with('success', __('toast.expense_category_created'));
    }

    public function updateCategory(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        $this->authorize('update', $expenseCategory);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:7'],
            'account_code' => ['nullable', 'string', 'regex:/^4[014]\d$/'],
        ]);

        $expenseCategory->update($validated);

        return redirect()->route('expenses.index', ['tab' => 'categories'])
            ->with('success', __('toast.expense_category_updated'));
    }

    public function destroyCategory(ExpenseCategory $expenseCategory): RedirectResponse
    {
        $this->authorize('delete', $expenseCategory);

        $expenseCategory->delete();

        return redirect()->route('expenses.index', ['tab' => 'categories'])
            ->with('success', __('toast.expense_category_deleted'));
    }

    public function storeRecurring(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'category_id' => ['nullable', 'exists:expense_categories,id'],
        ]);

        $recurring = $request->user()->recurringExpenses()->create($validated);

        // Generate expense for current month immediately
        $now = Carbon::now();
        $day = min($recurring->day_of_month, $now->daysInMonth);
        $date = Carbon::createFromDate($now->year, $now->month, $day);

        $shouldGenerate = true;
        if ($recurring->start_date && $now->startOfMonth()->lt($recurring->start_date->startOfMonth())) {
            $shouldGenerate = false;
        }
        if ($recurring->end_date && $now->startOfMonth()->gt($recurring->end_date->startOfMonth())) {
            $shouldGenerate = false;
        }

        if ($shouldGenerate) {
            $recurring->expenses()->create([
                'user_id' => $recurring->user_id,
                'category_id' => $recurring->category_id,
                'name' => $recurring->name,
                'description' => $recurring->description,
                'amount' => $recurring->amount,
                'date' => $date,
            ]);
        }

        return redirect()->route('expenses.index', ['tab' => 'recurring'])
            ->with('success', __('toast.recurring_expense_created'));
    }

    public function updateRecurring(Request $request, RecurringExpense $recurringExpense): RedirectResponse
    {
        $this->authorize('update', $recurringExpense);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'category_id' => ['nullable', 'exists:expense_categories,id'],
        ]);

        $recurringExpense->update($validated);

        return redirect()->route('expenses.index', ['tab' => 'recurring'])
            ->with('success', __('toast.recurring_expense_updated'));
    }

    public function destroyRecurring(RecurringExpense $recurringExpense): RedirectResponse
    {
        $this->authorize('delete', $recurringExpense);

        $recurringExpense->delete();

        return redirect()->route('expenses.index', ['tab' => 'recurring'])
            ->with('success', __('toast.recurring_expense_deleted'));
    }

    public function toggleRecurring(RecurringExpense $recurringExpense): RedirectResponse
    {
        $this->authorize('update', $recurringExpense);

        $recurringExpense->update(['is_active' => !$recurringExpense->is_active]);

        return redirect()->route('expenses.index', ['tab' => 'recurring'])
            ->with('success', __('toast.recurring_expense_updated'));
    }

    // --- Incoming Invoices ---

    private function syncIncomingExpense(IncomingInvoice $invoice): void
    {
        $category = ExpenseCategory::firstOrCreate(
            ['user_id' => $invoice->user_id, 'name' => 'Влезни фактури'],
            ['user_id' => $invoice->user_id, 'color' => '#f59e0b'],
        );

        $name = $invoice->supplier_name;
        if ($invoice->invoice_number) {
            $name .= ' #' . $invoice->invoice_number;
        }
        if ($invoice->client_id) {
            $client = $invoice->client;
            if ($client) {
                $name .= ' - ' . ($client->company ?: $client->name);
            }
        }

        Expense::updateOrCreate(
            ['incoming_invoice_id' => $invoice->id],
            [
                'user_id' => $invoice->user_id,
                'category_id' => $category->id,
                'name' => $name,
                'amount' => $invoice->amount,
                'date' => $invoice->date,
            ],
        );
    }

    public function storeIncoming(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'kind' => ['nullable', 'in:expense,goods,asset'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'amount' => ['required_without:items', 'nullable', 'numeric', 'min:0.01'],
            'currency' => ['required', 'string', 'max:3'],
            'date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'status' => ['required', 'in:unpaid,paid'],
            'paid_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required_with:items', 'numeric'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'document_type' => ['nullable', 'in:invoice,credit_note,debit_note'],
            'related_incoming_invoice_id' => ['nullable', 'integer'],
            'vat_regime' => ['nullable', 'in:standard,reverse_charge'],
            'reverse_charge_rate' => ['nullable', 'numeric', 'in:5,10,18'],
            'cost_center_id' => ['nullable', 'integer'],
            'expense_category_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('expense_categories', 'id')->where('user_id', $request->user()->id)],
        ]);
        $validated = $this->incomingDocument($request, $validated);

        $invoice = $request->user()->incomingInvoices()->create($validated);

        if (!empty($validated['items'])) {
            foreach ($validated['items'] as $item) {
                $invoice->items()->create($item);
            }
            $amount = (float) $invoice->items()->sum('total');
            if ($invoice->currency === 'MKD') {
                $amount = round($amount);
            }
            $invoice->update(['amount' => $amount]);
        }

        $this->syncIncomingExpense($invoice);

        $month = Carbon::parse($validated['date'])->format('Y-m');

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'incoming'])
            ->with('success', __('toast.incoming_invoice_created'));
    }

    public function updateIncoming(Request $request, IncomingInvoice $incomingInvoice): RedirectResponse
    {
        $this->authorize('update', $incomingInvoice);

        $validated = $request->validate([
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'kind' => ['nullable', 'in:expense,goods,asset'],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'amount' => ['required_without:items', 'nullable', 'numeric', 'min:0.01'],
            'currency' => ['required', 'string', 'max:3'],
            'date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'status' => ['required', 'in:unpaid,paid'],
            'paid_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required_with:items', 'numeric'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'document_type' => ['nullable', 'in:invoice,credit_note,debit_note'],
            'related_incoming_invoice_id' => ['nullable', 'integer'],
            'vat_regime' => ['nullable', 'in:standard,reverse_charge'],
            'reverse_charge_rate' => ['nullable', 'numeric', 'in:5,10,18'],
            'cost_center_id' => ['nullable', 'integer'],
            'expense_category_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('expense_categories', 'id')->where('user_id', $request->user()->id)],
        ]);
        $validated = $this->incomingDocument($request, $validated);

        $incomingInvoice->update($validated);

        $incomingInvoice->items()->delete();
        if (!empty($validated['items'])) {
            foreach ($validated['items'] as $item) {
                $incomingInvoice->items()->create($item);
            }
            $amount = (float) $incomingInvoice->items()->sum('total');
            if ($incomingInvoice->currency === 'MKD') {
                $amount = round($amount);
            }
            $incomingInvoice->update(['amount' => $amount]);
        }

        $this->syncIncomingExpense($incomingInvoice);

        $month = Carbon::parse($validated['date'])->format('Y-m');

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'incoming'])
            ->with('success', __('toast.incoming_invoice_updated'));
    }

    public function destroyIncoming(IncomingInvoice $incomingInvoice): RedirectResponse
    {
        $this->authorize('delete', $incomingInvoice);

        $month = $incomingInvoice->date->format('Y-m');
        Expense::where('incoming_invoice_id', $incomingInvoice->id)->delete();
        $incomingInvoice->delete();

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'incoming'])
            ->with('success', __('toast.incoming_invoice_deleted'));
    }

    public function toggleIncomingStatus(IncomingInvoice $incomingInvoice): RedirectResponse
    {
        $this->authorize('update', $incomingInvoice);

        // Платено by hand = a manual payment of what is still open (see PaymentService)
        app(\App\Services\Accounting\PaymentService::class)
            ->setPaidManually($incomingInvoice->user_id, $incomingInvoice, $incomingInvoice->status !== 'paid');

        $month = $incomingInvoice->date->format('Y-m');

        return redirect()->route('expenses.index', ['month' => $month, 'tab' => 'incoming'])
            ->with('success', __('toast.incoming_invoice_updated'));
    }

    /**
     * Влезен документ: книжно одобрение од добавувачот ги намалува обврската и претходниот ДДВ
     * (износот и количините се чуваат со негативен знак); пренесена обврска (чл. 32-а) — без ДДВ на
     * фактурата, ДДВ го пресметува примателот по избраната стапка.
     */
    private function incomingDocument(Request $request, array $v): array
    {
        $v['document_type'] = $v['document_type'] ?? 'invoice';
        $v['vat_regime'] = $v['vat_regime'] ?? 'standard';
        $v['reverse_charge_rate'] = (float) ($v['reverse_charge_rate'] ?? 18);
        $v['cost_center_id'] = $this->costCenterId($request, $v['cost_center_id'] ?? null);
        $v['related_incoming_invoice_id'] = !empty($v['related_incoming_invoice_id'])
            && $request->user()->incomingInvoices()->whereKey($v['related_incoming_invoice_id'])->exists() ? (int) $v['related_incoming_invoice_id'] : null;
        if ($v['vat_regime'] === 'reverse_charge' && !empty($v['items'])) {
            $v['items'] = array_map(fn ($i) => ['tax_rate' => 0] + $i, $v['items']);
        }
        if ($v['document_type'] === 'credit_note') {
            if (isset($v['amount'])) {
                $v['amount'] = -abs((float) $v['amount']);
            }
            if (!empty($v['items'])) {
                $v['items'] = array_map(fn ($i) => ['quantity' => -abs((float) $i['quantity'])] + $i, $v['items']);
            }
        }

        return $v;
    }

    private function costCenterId(Request $request, $id): ?int
    {
        return $id && \App\Models\CostCenter::where('user_id', $request->user()->id)->whereKey($id)->exists() ? (int) $id : null;
    }
}
