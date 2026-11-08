<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\PdfService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public function __construct(private \App\Services\Accounting\InvoiceDocumentService $documents)
    {
    }

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'create', 'store', 'edit', 'update', 'destroy',
                'duplicate', 'updateStatus', 'send', 'storno', 'createNote', 'storeNote', 'createAdvance', 'storeAdvance',
                'issue', 'revertToDraft', 'recordPayment', 'restore', 'forceDelete',
            ]),
        ];
    }

    public function index(Request $request): Response
    {
        $query = $request->user()->invoices()->with('client');

        // Filter by deleted status
        $showDeleted = $request->get('deleted') === '1';
        if ($showDeleted) {
            $query->onlyTrashed();
        }

        self::applyListFilters($query, $request);

        // Counts per quick filter, over the other filters (so the tabs show what each would list)
        $today = now()->toDateString();
        $counts = $showDeleted ? [] : (clone $query)->toBase()
            ->selectRaw("COUNT(*) as all_count,
                SUM(status = 'draft') as draft,
                SUM(status NOT IN ('draft', 'cancelled', 'paid') AND total - COALESCE(paid_amount, 0) > 0.009) as open,
                SUM(status NOT IN ('draft', 'cancelled', 'paid') AND total - COALESCE(paid_amount, 0) > 0.009 AND due_date < ?) as due,
                SUM(status = 'paid') as paid,
                SUM(status = 'cancelled') as cancelled", [$today])
            ->first();

        self::applyStatusFilter($query, $request->input('status'));

        // Totals of the listed invoices per currency; an invoice marked paid counts as fully collected
        $summary = $showDeleted ? [] : (clone $query)->toBase()->reorder()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->selectRaw("COALESCE(currency, 'MKD') as currency, COUNT(*) as cnt, SUM(total) as invoiced,
                SUM(CASE WHEN status = 'paid' THEN total ELSE LEAST(total, COALESCE(paid_amount, 0)) END) as paid,
                SUM(CASE WHEN status <> 'paid' AND due_date < ? THEN GREATEST(total - COALESCE(paid_amount, 0), 0) ELSE 0 END) as overdue", [$today])
            ->groupBy('currency')->orderByDesc('cnt')->get()
            ->map(fn ($r) => [
                'currency' => $r->currency, 'count' => (int) $r->cnt,
                'invoiced' => round((float) $r->invoiced, 2), 'paid' => round((float) $r->paid, 2),
                'open' => round((float) $r->invoiced - (float) $r->paid, 2), 'overdue' => round((float) $r->overdue, 2),
            ])->values();

        // Sorting
        $sortBy = $request->get('sort', 'created_at');
        $sortDir = $request->get('dir', 'desc');
        $allowedSorts = ['invoice_sequence', 'invoice_number', 'issue_date', 'due_date', 'status', 'total', 'created_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDir === 'asc' ? 'asc' : 'desc');
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;
        $invoices = $query->paginate($perPage)->withQueryString();

        // Get clients for filter dropdown
        $clients = $request->user()->clients()->orderBy('company')->orderBy('name')->get();

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'clients' => $clients,
            'showDeleted' => $showDeleted,
            'summary' => $summary,
            'counts' => $counts ? array_map('intval', (array) $counts) : null,
            'filters' => $request->only(['invoice', 'client', 'status', 'date_from', 'date_to', 'per_page', 'sort', 'dir']),
        ]);
    }

    /** Search, client and date filters of the invoice list (shared with the CSV export) */
    public static function applyListFilters($query, Request $request): void
    {
        if ($request->filled('invoice')) {
            $search = $request->invoice;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', '%' . $search . '%')
                  ->orWhere('invoice_prefix', 'like', '%' . $search . '%')
                  ->orWhere('invoice_sequence', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('client')) {
            $query->where('client_id', $request->client);
        }

        // d.m.Y from older links, Y-m-d from the date inputs
        foreach (['date_from' => '>=', 'date_to' => '<='] as $param => $op) {
            if ($request->filled($param) && ($date = self::parseFilterDate($request->input($param)))) {
                $query->whereDate('issue_date', $op, $date);
            }
        }
    }

    /** Status filter; 'open' (not yet collected) and 'due' (past the due date) are derived */
    public static function applyStatusFilter($query, ?string $status): void
    {
        if (!$status) {
            return;
        }
        $open = fn ($q) => $q->whereNotIn('status', ['draft', 'cancelled', 'paid'])->whereRaw('total - COALESCE(paid_amount, 0) > 0.009');
        match ($status) {
            'open' => $open($query),
            'due' => $open($query)->where('due_date', '<', now()->toDateString()),
            default => $query->where('status', $status),
        };
    }

    private static function parseFilterDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd.m.Y'] as $format) {
            try {
                return \Carbon\Carbon::createFromFormat($format, $value)->toDateString();
            } catch (\Exception) {
            }
        }

        return null;
    }

    public function create(Request $request): Response
    {
        $clients = $request->user()->clients()->with('branches')->orderBy('company')->orderBy('name')->get();
        $articles = $request->user()->articles()->where('is_active', true)->orderBy('name')->get();
        $bundles = $request->user()->bundles()->where('is_active', true)->with('bundleItems.article')->orderBy('name')->get();

        $currentYear = (int) date('Y');
        $nextSequence = Invoice::getNextSequence($request->user()->id, $currentYear);

        return Inertia::render('Invoices/Create', [
            'clients' => $clients,
            'articles' => $articles,
            'bundles' => $bundles,
            'currentYear' => $currentYear,
            'nextSequence' => $nextSequence,
            'advances' => $this->documents->openAdvances($request->user()),
            'costCenters' => $this->costCenters($request),
            'rates' => $this->rates(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $issueDate = \Carbon\Carbon::parse($request->issue_date);
        $invoiceYear = (int) $issueDate->year;
        $issue = $request->input('action') !== 'draft';

        $validated = $request->validate($this->rules($request), $this->messages());
        if ($issue && ($error = $this->lockedPeriodError($request, $validated['issue_date']))) {
            return back()->withInput()->withErrors(['issue_date' => $error]);
        }
        $validated = $this->foreign($request, $validated);

        if ($error = $this->vatError($request, $validated)) {
            return back()->withInput()->withErrors($error);
        }

        // Check for duplicate sequence number
        $exists = Invoice::withTrashed()
            ->where('user_id', $request->user()->id)
            ->where('invoice_year', $invoiceYear)
            ->where('invoice_sequence', $validated['invoice_sequence'])
            ->exists();

        if ($exists) {
            return back()->withInput()->withErrors([
                'invoice_sequence' => __('invoices.duplicate_number_error'),
            ]);
        }

        try {
            $invoice = $request->user()->invoices()->create([
                'invoice_number' => Invoice::formatInvoiceNumber($validated['invoice_prefix'] ?? null, $invoiceYear, $validated['invoice_sequence']),
                'invoice_prefix' => $validated['invoice_prefix'],
                'invoice_sequence' => $validated['invoice_sequence'],
                'invoice_year' => $invoiceYear,
                'client_id' => $validated['client_id'],
                'branch_id' => $validated['branch_id'] ?? null,
                'currency' => $validated['currency'],
                'issue_date' => $validated['issue_date'],
                'supply_date' => $validated['supply_date'] ?? $validated['issue_date'],
                'due_date' => $validated['due_date'],
                'tax_rate' => 0,
                'notes' => $validated['notes'],
                'vat_regime' => $validated['vat_regime'] ?? 'standard',
                'language' => $validated['language'],
                'vat_exemption' => $validated['vat_exemption'],
                'cost_center_id' => $this->costCenterId($request, $validated),
                // „Издади“ = издадена фактура; „Зачувај нацрт“ = не се книжи, не влегува во ДДВ и залиха
                'status' => $issue ? 'sent' : 'draft',
                'issued_at' => $issue ? now() : null,
                'subtotal' => 0,
                'tax_amount' => 0,
                'total' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'invoice_sequence' => __('invoices.duplicate_number_error'),
            ]);
        }

        $reverse = str_starts_with($validated['vat_regime'] ?? 'standard', 'reverse');
        foreach ($validated['items'] as $item) {
            $invoice->items()->create([
                'description' => $item['description'],
                'code' => $item['code'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                // Пренесување на даночна обврска: продавачот не пресметува ДДВ, го пресметува примателот
                'tax_rate' => $reverse ? 0 : $item['tax_rate'],
                'discount' => $item['discount'] ?? 0,
                'additional_discount' => $item['additional_discount'] ?? 0,
                'article_id' => $item['article_id'] ?? null,
                'bundle_id' => $item['bundle_id'] ?? null,
            ]);
        }

        $invoice->load('items');
        $invoice->calculateTotals();

        // Аванси одбиени во оваа (конечна) фактура
        if (!empty($validated['advance_ids'])) {
            $this->documents->applyAdvances($request->user(), $invoice, $validated['advance_ids']);
        }

        if (!$issue) {
            return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_draft_saved'));
        }

        // Залихата се намалува дури при издавање
        $this->documents->deductStock($invoice);

        return $this->afterIssue($request, $invoice, __('toast.invoice_created'));
    }

    /** е-Фактура: автоматско испраќање до УЈП ако е вклучено во поставките */
    private function afterIssue(Request $request, Invoice $invoice, string $message): RedirectResponse
    {
        $ef = \App\Models\EfakturaSetting::firstWhere('user_id', $request->user()->id);
        if ($ef?->auto_send && $ef->isReady()) {
            try {
                $r = \App\Services\EFaktura\UjpClient::for($request->user())->send($invoice->fresh(['items.article', 'client', 'related', 'advances.advanceInvoice']));
                $invoice->update(['efaktura_status' => 'sent', 'efaktura_status_code' => '01', 'efaktura_id' => $r['euid'], 'efaktura_qr_link' => $r['qr_link'], 'efaktura_sent_at' => now(), 'efaktura_error' => null]);
            } catch (\Throwable $e) {
                $invoice->update(['efaktura_status' => 'ready', 'efaktura_error' => mb_substr($e->getMessage(), 0, 2000)]);

                return redirect()->route('invoices.show', $invoice)->with('error', __('efaktura.auto_send_failed', ['error' => $e->getMessage()]));
            }
        }

        return redirect()->route('invoices.show', $invoice)->with('success', $message);
    }

    public function show(Invoice $invoice): Response
    {
        $this->authorize('view', $invoice);

        $invoice->load(['client', 'branch', 'items', 'user.agency', 'user.bankAccounts', 'related:id,invoice_number,document_type,issue_date',
            'relatedDocuments:id,related_invoice_id,invoice_number,document_type,issue_date,total,currency', 'advances.advanceInvoice:id,invoice_number,issue_date',
            'advanceUsages.invoice:id,invoice_number,issue_date', 'costCenter:id,code,name']);

        return Inertia::render('Invoices/Show', [
            'invoice' => $invoice,
            'locked' => $invoice->isLocked(),
            'payable' => $invoice->payable,
            'openAmount' => $invoice->isDraft() ? 0 : app(\App\Services\Accounting\PaymentService::class)->openAmount($invoice),
            // null = може да се врати во нацрт; инаку причина зошто не
            'revertBlocker' => $invoice->isDraft() ? null : $invoice->revertBlocker(),
            'stornoReasons' => collect(Invoice::STORNO_REASONS)->map(fn ($c) => ['code' => $c, 'label' => __("documents.reason_{$c}")]),
        ]);
    }

    public function edit(Invoice $invoice, Request $request): Response|RedirectResponse
    {
        $this->authorize('update', $invoice);
        if (!$invoice->isDraft()) {
            return redirect()->route('invoices.show', $invoice)->with('error', __('documents.issued_locked'));
        }

        $clients = $request->user()->clients()->with('branches')->orderBy('company')->orderBy('name')->get();
        $articles = $request->user()->articles()->where('is_active', true)->orderBy('name')->get();
        $bundles = $request->user()->bundles()->where('is_active', true)->with('bundleItems.article')->orderBy('name')->get();
        $invoice->load(['items', 'advances']);

        return Inertia::render('Invoices/Edit', [
            'invoice' => $invoice,
            'clients' => $clients,
            'articles' => $articles,
            'bundles' => $bundles,
            'advances' => $this->documents->openAdvances($request->user(), null, $invoice->id),
            'costCenters' => $this->costCenters($request),
            'rates' => $this->rates(),
        ]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        // Се менува само нацрт; издадената фактура се исправа со сторно или книжно одобрение/задолжение
        if (!$invoice->isDraft() || $invoice->document_type !== 'invoice') {
            return redirect()->route('invoices.show', $invoice)->with('error', __('documents.issued_locked'));
        }

        $issueDate = \Carbon\Carbon::parse($request->issue_date);
        $invoiceYear = (int) $issueDate->year;
        $issue = $request->input('action') === 'issue';

        $validated = $request->validate($this->rules($request, $invoice), $this->messages());
        $validated = $this->foreign($request, $validated);

        if ($error = $this->vatError($request, $validated)) {
            return back()->withInput()->withErrors($error);
        }
        if ($issue && ($error = $this->lockedPeriodError($request, $validated['issue_date']))) {
            return back()->withInput()->withErrors(['issue_date' => $error]);
        }

        // Check for duplicate sequence number (excluding current invoice)
        $exists = Invoice::withTrashed()
            ->where('user_id', $request->user()->id)
            ->where('invoice_year', $invoiceYear)
            ->where('invoice_sequence', $validated['invoice_sequence'])
            ->where('id', '!=', $invoice->id)
            ->exists();

        if ($exists) {
            return back()->withInput()->withErrors([
                'invoice_sequence' => __('invoices.duplicate_number_error'),
            ]);
        }

        $invoice->update([
            'invoice_number' => Invoice::formatInvoiceNumber($validated['invoice_prefix'] ?? null, $invoiceYear, $validated['invoice_sequence']),
            'client_id' => $validated['client_id'],
            'branch_id' => $validated['branch_id'] ?? null,
            'currency' => $validated['currency'],
            'issue_date' => $validated['issue_date'],
            'supply_date' => $validated['supply_date'] ?? $validated['issue_date'],
            'due_date' => $validated['due_date'],
            'invoice_prefix' => $validated['invoice_prefix'],
            'invoice_sequence' => $validated['invoice_sequence'],
            'invoice_year' => $invoiceYear,
            'notes' => $validated['notes'],
            'vat_regime' => $validated['vat_regime'] ?? 'standard',
            'language' => $validated['language'],
            'vat_exemption' => $validated['vat_exemption'],
            'cost_center_id' => $this->costCenterId($request, $validated),
        ]);

        // Нацртот нема движење на залиха: ставките само се заменуваат
        $invoice->items()->delete();

        $reverse = str_starts_with($validated['vat_regime'] ?? 'standard', 'reverse');
        foreach ($validated['items'] as $item) {
            $invoice->items()->create([
                'description' => $item['description'],
                'code' => $item['code'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'tax_rate' => $reverse ? 0 : $item['tax_rate'],
                'discount' => $item['discount'] ?? 0,
                'additional_discount' => $item['additional_discount'] ?? 0,
                'article_id' => $item['article_id'] ?? null,
                'bundle_id' => $item['bundle_id'] ?? null,
            ]);
        }

        $invoice->load('items');
        $invoice->calculateTotals();
        $this->documents->applyAdvances($request->user(), $invoice, $validated['advance_ids'] ?? []);

        if ($issue) {
            return $this->issueInvoice($request, $invoice);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_draft_saved'));
    }

    /** „Издади“: нацртот станува фактура — се книжи, влегува во ДДВ и ја намалува залихата. */
    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        if (!$invoice->isDraft()) {
            return back()->with('error', __('documents.already_issued'));
        }
        if ($error = $this->lockedPeriodError($request, $invoice->issue_date->toDateString())) {
            return back()->with('error', $error);
        }
        $invoice->load('items');
        if ($invoice->items->isEmpty()) {
            return back()->with('error', __('documents.issue_no_items'));
        }

        return $this->issueInvoice($request, $invoice);
    }

    private function issueInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $invoice->forceFill(['status' => 'sent', 'issued_at' => $invoice->issued_at ?? now()])->save();
        $this->documents->deductStock($invoice->load('items'));

        return $this->afterIssue($request, $invoice, __('toast.invoice_issued'));
    }

    /**
     * „Врати во нацрт“: само додека фактурата не излегла од програмата
     * (нема е-Фактура, плаќања, поврзани документи, периодот е отворен).
     */
    public function revertToDraft(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        if ($reason = $invoice->revertBlocker()) {
            return back()->with('error', $reason);
        }
        $this->documents->restoreStock($invoice->load('items'));
        // issued_at останува: фактура што еднаш била издадена не смее трајно да се избрише
        $invoice->forceFill(['status' => 'draft', 'paid_date' => null])->save();

        return back()->with('success', __('toast.invoice_reverted'));
    }

    /** Евидентирај плаќање (делумно или целосно) — рачна наплата без банкарски извод. */
    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        if ($invoice->isDraft() || $invoice->status === 'cancelled') {
            return back()->with('error', __('documents.payment_not_issued'));
        }
        $payments = app(\App\Services\Accounting\PaymentService::class);
        $open = $payments->openAmount($invoice);
        $v = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . max($open, 0.01)],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.max' => __('documents.payment_over_open', ['open' => number_format($open, 2, ',', '.')]),
        ]);
        if ($error = $this->lockedPeriodError($request, $v['date'])) {
            return back()->with('error', $error);
        }
        $payments->allocate($request->user()->id, $invoice, (float) $v['amount'], $v['date'], null, 'manual', $v['note'] ?? null);

        return back()->with('success', __('toast.payment_recorded'));
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->authorize('delete', $invoice);
        // Се брише само нацрт; издадена фактура се сторнира (бројот мора да остане во евиденцијата)
        if (!$invoice->isDraft()) {
            return redirect()->route('invoices.show', $invoice)->with('error', __('documents.issued_delete'));
        }
        if ($invoice->isLocked() || $invoice->relatedDocuments()->exists() || $invoice->advanceUsages()->exists()) {
            return redirect()->route('invoices.show', $invoice)->with('error', __('documents.locked_delete'));
        }

        $this->documents->clearAdvances($invoice);
        // Пребивањата на книжно одобрение со основната фактура
        app(\App\Services\Accounting\PaymentService::class)->removeForSource($invoice);
        \App\Models\PaymentAllocation::where('document_type', 'invoice')->where('document_id', $invoice->id)->where('kind', 'credit')->delete();

        $invoice->items()->delete();
        $invoice->delete();

        return redirect()->route('invoices.index')->with('success', __('toast.invoice_deleted'));
    }

    public function duplicate(Invoice $invoice, Request $request): Response
    {
        $this->authorize('view', $invoice);

        $invoice->load('items');
        $clients = $request->user()->clients()->with('branches')->orderBy('company')->orderBy('name')->get();
        $articles = $request->user()->articles()->where('is_active', true)->orderBy('name')->get();
        $bundles = $request->user()->bundles()->where('is_active', true)->with('bundleItems.article')->orderBy('name')->get();

        $currentYear = (int) date('Y');
        $nextSequence = Invoice::getNextSequence($request->user()->id, $currentYear);

        return Inertia::render('Invoices/Create', [
            'invoice' => $invoice,
            'clients' => $clients,
            'articles' => $articles,
            'bundles' => $bundles,
            'currentYear' => $currentYear,
            'nextSequence' => $nextSequence,
            'isDuplicate' => true,
            'advances' => $this->documents->openAdvances($request->user()),
            'costCenters' => $this->costCenters($request),
            'rates' => $this->rates(),
        ]);
    }

    /**
     * Брза промена на статус од листата/деталите.
     * Нацрт → „Издадена“ оди преку issue(); откажување на издадена = сторно; „неплатена“ не постои
     * (статусот се пресметува од плаќањата). Останува: рачно „платена“ и враќање од „платена“.
     */
    public function updateStatus(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $validated = $request->validate([
            'status' => ['required', 'in:sent,paid,cancelled'],
        ]);

        if ($validated['status'] === 'cancelled') {
            // Нацрт може да се откаже (не е книжен); издадена фактура само сторно
            if (!$invoice->isDraft()) {
                return back()->with('error', __('documents.cancel_use_storno'));
            }
            $invoice->update(['status' => 'cancelled']);

            return back()->with('success', __('toast.invoice_updated'));
        }

        if ($invoice->isDraft()) {
            return $this->issue($request, $invoice);
        }
        if ($invoice->status === 'cancelled') {
            return back()->with('error', __('documents.cancelled_locked'));
        }

        $payments = app(\App\Services\Accounting\PaymentService::class);
        $wasPaid = $invoice->status === 'paid';
        if ($validated['status'] === 'paid' && !$wasPaid) {
            // „Платена“ рачно = рачно плаќање на целиот отворен износ
            $payments->setPaidManually($request->user()->id, $invoice, true);
        } elseif ($wasPaid && $validated['status'] === 'sent') {
            $payments->setPaidManually($request->user()->id, $invoice, false);
        }

        return back()->with('success', __('toast.invoice_updated'));
    }

    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('view', $invoice);

        $validated = $request->validate([
            'to' => ['required', 'email'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $pdfService = new PdfService();
        $pdfPath = $pdfService->generateInvoicePdf($invoice);

        try {
            $mail = new InvoiceMail($invoice, $validated['body'], $pdfPath);
            $mail->subject($validated['subject']);

            Mail::to($validated['to'])->send($mail);

            // Update status to sent if currently draft
            if ($invoice->status === 'draft') {
                $invoice->update(['status' => 'sent']);
            }

            $invoice->update(['last_sent_at' => now()]);
        } finally {
            $pdfService->cleanup($pdfPath);
        }

        return back()->with('success', __('toast.invoice_sent_email'));
    }

    public function restore(int $id, Request $request): RedirectResponse
    {
        $invoice = Invoice::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $invoice->restore();

        // Deleting gave the stock back, so take it out again (a draft never had stock out)
        if (!in_array($invoice->status, ['cancelled', 'draft'], true)) {
            $this->documents->deductStock($invoice);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_restored'));
    }

    public function forceDelete(int $id, Request $request): RedirectResponse
    {
        $invoice = Invoice::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        // Трајно се брише само нацрт што никогаш не бил издаден; издадените се чуваат (ЗДДВ чл. 56)
        if (!$invoice->isDraft() || $invoice->issued_at || $invoice->efaktura_id) {
            return back()->with('error', __('documents.force_delete_issued'));
        }

        $invoice->items()->delete();
        $invoice->forceDelete();

        return redirect()->route('invoices.index', ['deleted' => 1])->with('success', __('toast.invoice_permanently_deleted'));
    }

    /**
     * Не-обврзник за ДДВ на датумот на фактурата не смее да искажува ДДВ (чл. 32 т.3 ЗДДВ:
     * искажаниот ДДВ се должи). Returns validation errors, or null when fine.
     */
    private function vatError(Request $request, array $validated): ?array
    {
        $payer = \App\Services\Accounting\VatService::isPayerOn($request->user()->agency, $validated['issue_date']);
        if (str_starts_with($validated['vat_regime'] ?? 'standard', 'reverse')) {
            $client = $request->user()->clients()->find($validated['client_id']);
            if (!$payer || !$client || $client->is_foreign || !$client->tax_number) {
                return ['vat_regime' => __('documents.reverse_charge_invalid')];
            }
        }
        if ($payer) {
            return null;
        }
        foreach ($validated['items'] as $i => $item) {
            if ((float) $item['tax_rate'] > 0) {
                return ["items.{$i}.tax_rate" => __('vat.non_payer_tax_blocked', ['date' => \Carbon\Carbon::parse($validated['issue_date'])->format('d.m.Y')])];
            }
        }

        return null;
    }

    /** е-Фактура: рачен внес на статусот и eID додека не е поврзано директното испраќање до УЈП */
    public function efaktura(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $v = $request->validate([
            'efaktura_status' => ['nullable', 'in:ready,sent,accepted,rejected'],
            'efaktura_id' => ['nullable', 'string', 'max:80'],
        ]);
        // Внес на EUID за фактура внесена рачно во е-Фактура на УЈП; испратената преку програмата не се менува
        if ($invoice->efaktura_status_code && $invoice->efaktura_id && !in_array($invoice->efaktura_status, ['rejected'], true)) {
            return back()->with('error', __('efaktura.manual_not_allowed'));
        }
        $invoice->update($v + ['efaktura_sent_at' => $v['efaktura_status'] ? ($invoice->efaktura_sent_at ?? now()) : null]);

        return back()->with('success', __('efaktura.saved'));
    }

    // ---------------------------------------------------------------- документи кон фактура

    /** Сторно на цела фактура (со причина од шифрарникот на УЈП) */
    public function storno(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $v = $request->validate([
            'date' => ['required', 'date'],
            'reason_code' => ['required', 'in:' . implode(',', Invoice::STORNO_REASONS)],
            'reason' => ['nullable', 'string', 'max:255', 'required_if:reason_code,S-5'],
        ]);
        if ($error = $this->lockedPeriodError($request, $v['date'])) {
            return back()->with('error', $error);
        }
        try {
            $storno = $this->documents->storno($request->user(), $invoice, $v['date'], $v['reason_code'], $v['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->afterIssue($request, $storno, __('documents.storno_created', ['number' => $storno->invoice_number]));
    }

    /** Книжно одобрение / задолжение кон фактура (или без фактура, само кон купувач) */
    public function createNote(Request $request): Response
    {
        $type = $request->get('type') === 'debit_note' ? 'debit_note' : 'credit_note';
        $original = $request->filled('invoice') ? $request->user()->invoices()->with(['items', 'client'])->find($request->get('invoice')) : null;
        if ($original) {
            $this->authorize('view', $original);
        }

        return Inertia::render('Invoices/Note', [
            'type' => $type,
            'original' => $original,
            'clients' => $request->user()->clients()->orderBy('company')->orderBy('name')->get(['id', 'name', 'company', 'is_foreign', 'tax_number']),
            'articles' => $request->user()->articles()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'price', 'tax_rate']),
            'reasons' => collect(['C01', 'C02', 'C03', 'C04', 'C05', 'C06', 'C07'])->map(fn ($c) => ['code' => $c, 'label' => __("documents.reason_{$c}")]),
            'costCenters' => $this->costCenters($request),
        ]);
    }

    public function storeNote(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'type' => ['required', 'in:credit_note,debit_note'],
            'related_invoice_id' => ['nullable', 'integer'],
            'client_id' => ['required_without:related_invoice_id', 'nullable', 'integer'],
            'currency' => ['required_without:related_invoice_id', 'nullable', 'in:MKD,EUR,USD'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'reason_code' => ['nullable', 'string', 'max:10'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'cost_center_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.code' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.article_id' => ['nullable', 'integer'],
            'items.*.bundle_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $original = !empty($v['related_invoice_id']) ? $user->invoices()->findOrFail($v['related_invoice_id']) : null;
        if (!$original && !$user->clients()->whereKey($v['client_id'])->exists()) {
            abort(422);
        }
        if ($error = $this->lockedPeriodError($request, $v['issue_date'])) {
            return back()->withInput()->with('error', $error);
        }
        $payer = \App\Services\Accounting\VatService::isPayerOn($user->agency, $v['issue_date']);
        $articles = $user->articles()->pluck('id')->flip();
        $lines = array_map(fn ($l) => [
            'tax_rate' => $payer && !$original?->isReverseCharge() ? $l['tax_rate'] : 0,
            'article_id' => isset($l['article_id']) && $articles->has($l['article_id']) ? $l['article_id'] : null,
        ] + $l, $v['items']);
        $v['cost_center_id'] = $this->costCenterId($request, $v);

        $note = $this->documents->note($user, $v['type'], $original, $v, $lines);

        return $this->afterIssue($request, $note, __('documents.note_created', ['number' => $note->invoice_number]));
    }

    /** Авансна фактура: ДДВ на примен аванс (чл. 14 ЗДДВ) */
    public function createAdvance(Request $request): Response
    {
        return Inertia::render('Invoices/Advance', [
            'clients' => $request->user()->clients()->where('partner_type', '!=', 'supplier')->orderBy('company')->orderBy('name')->get(['id', 'name', 'company']),
            'costCenters' => $this->costCenters($request),
        ]);
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'client_id' => ['required', 'integer'],
            'currency' => ['required', 'in:MKD,EUR,USD'],
            'issue_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'tax_rate' => ['required', 'numeric', 'in:0,5,10,18'],
            'notes' => ['nullable', 'string'],
            'cost_center_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        abort_unless($user->clients()->whereKey($v['client_id'])->exists(), 422);
        if ($error = $this->lockedPeriodError($request, $v['issue_date'])) {
            return back()->withInput()->with('error', $error);
        }
        if (!\App\Services\Accounting\VatService::isPayerOn($user->agency, $v['issue_date'])) {
            $v['tax_rate'] = 0;
        }
        $v['cost_center_id'] = $this->costCenterId($request, $v);
        $advance = $this->documents->advance($user, $v);

        return $this->afterIssue($request, $advance, __('documents.advance_created', ['number' => $advance->invoice_number]));
    }

    /**
     * Фактура кон странски купувач: без ДДВ (извоз чл. 24 или услуга со место на промет во странство
     * чл. 14), основ за ослободување и јазик на документот (стандардно англиски).
     */
    private function foreign(Request $request, array $v): array
    {
        $client = $request->user()->clients()->find($v['client_id'] ?? null);
        if (!$client?->is_foreign) {
            return ['language' => $v['language'] ?? 'mk', 'vat_exemption' => null] + $v;
        }
        $v['vat_regime'] = 'standard';
        $v['vat_exemption'] = $v['vat_exemption'] ?? 'export_goods';
        $v['language'] = $v['language'] ?? 'en';
        $v['items'] = array_map(fn ($i) => ['tax_rate' => 0] + $i, $v['items']);

        return $v;
    }

    private function lockedPeriodError(Request $request, string $date): ?string
    {
        $locked = $request->user()->agency?->locked_until;

        return $locked && $date <= $locked->toDateString() ? __('books.period_locked', ['date' => $locked->format('d.m.Y')]) : null;
    }

    private function costCenters(Request $request): array
    {
        return \App\Models\CostCenter::where('user_id', $request->user()->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->all();
    }

    private function costCenterId(Request $request, array $validated): ?int
    {
        $id = $validated['cost_center_id'] ?? null;

        return $id && \App\Models\CostCenter::where('user_id', $request->user()->id)->whereKey($id)->exists() ? (int) $id : null;
    }

    /**
     * Правила за фактура (нова и уреди). Клиентот, филијалата, артиклите и пакетите мора да
     * припаѓаат на најавената фирма — инаку туѓа фирма би можела да ја смени нечија залиха.
     */
    private function rules(Request $request, ?Invoice $invoice = null): array
    {
        $uid = $request->user()->id;
        $clientId = (int) $request->input('client_id');

        return [
            'client_id' => ['required', \Illuminate\Validation\Rule::exists('clients', 'id')->where('user_id', $uid)->whereNull('deleted_at')],
            'branch_id' => ['nullable', \Illuminate\Validation\Rule::exists('client_branches', 'id')->where('client_id', $clientId)],
            'currency' => ['required', 'in:MKD,EUR,USD'],
            'issue_date' => ['required', 'date'],
            // Датум на промет (ЗДДВ чл. 53 ст. 10 т. 4); празно = датумот на издавање
            'supply_date' => ['nullable', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'invoice_sequence' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            // Само законските стапки: 18 / 10 / 5 / 0 %
            'items.*.tax_rate' => ['required', 'numeric', function ($attribute, $value, $fail) {
                if (!in_array((float) $value, [0.0, 5.0, 10.0, 18.0], true)) {
                    $fail(__('invoices.item_tax_rate_in'));
                }
            }],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.additional_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.code' => ['nullable', 'string', 'max:255'],
            'items.*.article_id' => ['required_without:items.*.bundle_id', 'nullable', \Illuminate\Validation\Rule::exists('articles', 'id')->where('user_id', $uid)],
            'items.*.bundle_id' => ['required_without:items.*.article_id', 'nullable', \Illuminate\Validation\Rule::exists('bundles', 'id')->where('user_id', $uid)],
            'vat_regime' => ['nullable', 'in:standard,reverse_construction,reverse_waste'],
            'cost_center_id' => ['nullable', 'integer'],
            'advance_ids' => ['nullable', 'array'],
            'advance_ids.*' => ['integer'],
            'language' => ['nullable', 'in:mk,en,mk_en'],
            'vat_exemption' => ['nullable', 'in:export_goods,foreign_services'],
        ];
    }

    /** Разбирливи пораки за ставките („Ставка 2: изберете артикл“) */
    private function messages(): array
    {
        return [
            'items.*.article_id.required_without' => __('invoices.item_article_required'),
            'items.*.bundle_id.required_without' => __('invoices.item_article_required'),
            'items.*.description.required' => __('invoices.item_article_required'),
            'items.*.quantity.min' => __('invoices.item_quantity_min'),
            'items.*.quantity.required' => __('invoices.item_quantity_min'),
            'items.min' => __('invoices.items_required'),
            'items.required' => __('invoices.items_required'),
        ];
    }

    /** Последни курсеви на НБРМ (средни) за денарска противвредност и конверзија на цени во формата. */
    private function rates(): array
    {
        $out = [];
        foreach (['EUR', 'USD'] as $code) {
            $rate = \App\Models\ExchangeRate::where('currency_code', $code)->where('date', '<=', now()->toDateString())->orderByDesc('date')->first();
            if ($rate) {
                $out[$code] = ['rate' => round((float) $rate->rate / max((int) $rate->unit, 1), 6), 'date' => $rate->date->format('d.m.Y')];
            }
        }

        return $out;
    }
}

