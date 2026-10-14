<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Models\Article;
use App\Models\Bundle;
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

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'create', 'store', 'edit', 'update', 'destroy',
                'duplicate', 'updateStatus', 'send',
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

        // Filter by invoice number (search in formatted number parts)
        if ($request->filled('invoice')) {
            $search = $request->invoice;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', '%' . $search . '%')
                  ->orWhere('invoice_prefix', 'like', '%' . $search . '%')
                  ->orWhere('invoice_sequence', 'like', '%' . $search . '%');
            });
        }

        // Filter by client
        if ($request->filled('client')) {
            $query->where('client_id', $request->client);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by date range (format: d.m.Y)
        if ($request->filled('date_from')) {
            try {
                $dateFrom = \Carbon\Carbon::createFromFormat('d.m.Y', $request->date_from);
                $query->whereDate('issue_date', '>=', $dateFrom);
            } catch (\Exception $e) {
                // Invalid date format, ignore filter
            }
        }
        if ($request->filled('date_to')) {
            try {
                $dateTo = \Carbon\Carbon::createFromFormat('d.m.Y', $request->date_to);
                $query->whereDate('issue_date', '<=', $dateTo);
            } catch (\Exception $e) {
                // Invalid date format, ignore filter
            }
        }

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
            'filters' => $request->only(['invoice', 'client', 'status', 'date_from', 'date_to', 'per_page', 'sort', 'dir']),
        ]);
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
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $issueDate = \Carbon\Carbon::parse($request->issue_date);
        $invoiceYear = (int) $issueDate->year;

        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'branch_id' => ['nullable', 'exists:client_branches,id'],
            'currency' => ['required', 'in:MKD,EUR,USD'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'invoice_sequence' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.additional_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.code' => ['nullable', 'string', 'max:255'],
            'items.*.article_id' => ['required_without:items.*.bundle_id', 'nullable', 'exists:articles,id'],
            'items.*.bundle_id' => ['required_without:items.*.article_id', 'nullable', 'exists:bundles,id'],
        ]);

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
                'due_date' => $validated['due_date'],
                'tax_rate' => 0,
                'notes' => $validated['notes'],
                'status' => 'draft',
                'subtotal' => 0,
                'tax_amount' => 0,
                'total' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'invoice_sequence' => __('invoices.duplicate_number_error'),
            ]);
        }

        foreach ($validated['items'] as $item) {
            $invoice->items()->create([
                'description' => $item['description'],
                'code' => $item['code'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'tax_rate' => $item['tax_rate'],
                'discount' => $item['discount'] ?? 0,
                'additional_discount' => $item['additional_discount'] ?? 0,
                'article_id' => $item['article_id'] ?? null,
                'bundle_id' => $item['bundle_id'] ?? null,
            ]);

            // Deduct stock for articles with inventory tracking
            if (!empty($item['article_id'])) {
                $article = Article::find($item['article_id']);
                if ($article && $article->track_inventory) {
                    $article->deductStock($item['quantity'], 'invoice', $invoice->id);
                }
            }

            // Deduct component stocks for bundles
            if (!empty($item['bundle_id'])) {
                $bundle = Bundle::with('bundleItems.article')->find($item['bundle_id']);
                if ($bundle) {
                    $bundle->deductComponentStocks($item['quantity'], 'invoice', $invoice->id);
                }
            }
        }

        $invoice->calculateTotals();

        return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_created'));
    }

    public function show(Invoice $invoice): Response
    {
        $this->authorize('view', $invoice);

        $invoice->load(['client', 'branch', 'items', 'user.agency', 'user.bankAccounts']);

        return Inertia::render('Invoices/Show', [
            'invoice' => $invoice,
        ]);
    }

    public function edit(Invoice $invoice, Request $request): Response
    {
        $this->authorize('update', $invoice);

        $clients = $request->user()->clients()->with('branches')->orderBy('company')->orderBy('name')->get();
        $articles = $request->user()->articles()->where('is_active', true)->orderBy('name')->get();
        $bundles = $request->user()->bundles()->where('is_active', true)->with('bundleItems.article')->orderBy('name')->get();
        $invoice->load('items');

        return Inertia::render('Invoices/Edit', [
            'invoice' => $invoice,
            'clients' => $clients,
            'articles' => $articles,
            'bundles' => $bundles,
        ]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $issueDate = \Carbon\Carbon::parse($request->issue_date);
        $invoiceYear = (int) $issueDate->year;

        $validated = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'branch_id' => ['nullable', 'exists:client_branches,id'],
            'currency' => ['required', 'in:MKD,EUR,USD'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'invoice_sequence' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,sent,unpaid,paid,overdue,cancelled'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.additional_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.code' => ['nullable', 'string', 'max:255'],
            'items.*.article_id' => ['required_without:items.*.bundle_id', 'nullable', 'exists:articles,id'],
            'items.*.bundle_id' => ['required_without:items.*.article_id', 'nullable', 'exists:bundles,id'],
        ]);

        if ($error = $this->vatError($request, $validated)) {
            return back()->withInput()->withErrors($error);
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

        // Restore stock from old items before replacing (a cancelled invoice already gave its stock back)
        $wasCancelled = $invoice->status === 'cancelled';
        if (!$wasCancelled) {
            $this->restoreStockForInvoice($invoice);
        }

        $invoice->update([
            'invoice_number' => Invoice::formatInvoiceNumber($validated['invoice_prefix'] ?? null, $invoiceYear, $validated['invoice_sequence']),
            'client_id' => $validated['client_id'],
            'branch_id' => $validated['branch_id'] ?? null,
            'currency' => $validated['currency'],
            'issue_date' => $validated['issue_date'],
            'due_date' => $validated['due_date'],
            'invoice_prefix' => $validated['invoice_prefix'],
            'invoice_sequence' => $validated['invoice_sequence'],
            'invoice_year' => $invoiceYear,
            'notes' => $validated['notes'],
            'status' => $validated['status'],
            'paid_date' => $validated['status'] === 'paid' ? now() : null,
        ]);

        // Delete old items and create new ones
        $invoice->items()->delete();

        foreach ($validated['items'] as $item) {
            $invoice->items()->create([
                'description' => $item['description'],
                'code' => $item['code'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'tax_rate' => $item['tax_rate'],
                'discount' => $item['discount'] ?? 0,
                'additional_discount' => $item['additional_discount'] ?? 0,
                'article_id' => $item['article_id'] ?? null,
                'bundle_id' => $item['bundle_id'] ?? null,
            ]);
        }

        $invoice->load('items');

        // A cancelled invoice is not a stock output
        if ($validated['status'] !== 'cancelled') {
            $this->deductStockForInvoice($invoice);
        }

        $invoice->calculateTotals();

        return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_updated'));
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->authorize('delete', $invoice);

        if ($invoice->status !== 'cancelled') {
            $this->restoreStockForInvoice($invoice);
        }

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
        ]);
    }

    public function updateStatus(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $validated = $request->validate([
            'status' => ['required', 'in:draft,sent,unpaid,paid,overdue,cancelled'],
        ]);

        $wasCancelled = $invoice->status === 'cancelled';
        $isCancelled = $validated['status'] === 'cancelled';

        $wasPaid = $invoice->status === 'paid';
        $invoice->update([
            'status' => $validated['status'],
            'paid_date' => $validated['status'] === 'paid' ? now() : null,
        ]);

        // „Платено“ by hand = a manual payment of what is still open; leaving „платено“ removes it
        $payments = app(\App\Services\Accounting\PaymentService::class);
        if ($validated['status'] === 'paid' && !$wasPaid) {
            $payments->setPaidManually($request->user()->id, $invoice, true);
        } elseif ($wasPaid && $validated['status'] !== 'paid') {
            $payments->setPaidManually($request->user()->id, $invoice, false);
            $invoice->forceFill(['status' => $validated['status']])->saveQuietly();
        }

        // Cancelling gives the stock back; un-cancelling takes it out again
        if (!$wasCancelled && $isCancelled) {
            $this->restoreStockForInvoice($invoice);
        } elseif ($wasCancelled && !$isCancelled) {
            $this->deductStockForInvoice($invoice);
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

        // Deleting gave the stock back, so take it out again
        if ($invoice->status !== 'cancelled') {
            $this->deductStockForInvoice($invoice);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('toast.invoice_restored'));
    }

    public function forceDelete(int $id, Request $request): RedirectResponse
    {
        $invoice = Invoice::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $invoice->items()->delete();
        $invoice->forceDelete();

        return redirect()->route('invoices.index', ['deleted' => 1])->with('success', __('toast.invoice_permanently_deleted'));
    }

    /**
     * Restore stock for all items in an invoice that have tracked articles or bundles.
     */
    private function restoreStockForInvoice(Invoice $invoice): void
    {
        foreach ($invoice->items as $item) {
            if ($item->article_id) {
                $article = Article::find($item->article_id);
                if ($article && $article->track_inventory) {
                    $article->addStock(
                        $item->quantity,
                        "Restored: invoice #{$invoice->invoice_number}",
                        'adjustment',
                        'invoice_restore',
                        $invoice->id
                    );
                }
            }

            if ($item->bundle_id) {
                $bundle = Bundle::with('bundleItems.article')->find($item->bundle_id);
                if ($bundle) {
                    $bundle->restoreComponentStocks($item->quantity, 'invoice_restore', $invoice->id);
                }
            }
        }
    }

    /**
     * Deduct stock for all items in an invoice that have tracked articles or bundles.
     */
    private function deductStockForInvoice(Invoice $invoice): void
    {
        foreach ($invoice->items as $item) {
            if ($item->article_id) {
                $article = Article::find($item->article_id);
                if ($article && $article->track_inventory) {
                    $article->deductStock($item->quantity, 'invoice', $invoice->id);
                }
            }

            if ($item->bundle_id) {
                $bundle = Bundle::with('bundleItems.article')->find($item->bundle_id);
                if ($bundle) {
                    $bundle->deductComponentStocks($item->quantity, 'invoice', $invoice->id);
                }
            }
        }
    }

    /**
     * Не-обврзник за ДДВ на датумот на фактурата не смее да искажува ДДВ (чл. 32 т.3 ЗДДВ:
     * искажаниот ДДВ се должи). Returns validation errors, or null when fine.
     */
    private function vatError(Request $request, array $validated): ?array
    {
        if (\App\Services\Accounting\VatService::isPayerOn($request->user()->agency, $validated['issue_date'])) {
            return null;
        }
        foreach ($validated['items'] as $i => $item) {
            if ((float) $item['tax_rate'] > 0) {
                return ["items.{$i}.tax_rate" => __('vat.non_payer_tax_blocked', ['date' => \Carbon\Carbon::parse($validated['issue_date'])->format('d.m.Y')])];
            }
        }

        return null;
    }

    /** е-Фактура: UBL 2.1 XML на фактурата */
    public function ubl(Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        $xml = app(\App\Services\EFaktura\UblInvoice::class)->build($invoice);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="e-faktura-' . str_replace(['/', ' '], '-', $invoice->invoice_number) . '.xml"',
        ]);
    }

    /** е-Фактура: рачен внес на статусот и eID додека не е поврзано директното испраќање до УЈП */
    public function efaktura(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $v = $request->validate([
            'efaktura_status' => ['nullable', 'in:ready,sent,accepted,rejected'],
            'efaktura_id' => ['nullable', 'string', 'max:80'],
        ]);
        $invoice->update($v + ['efaktura_sent_at' => $v['efaktura_status'] ? ($invoice->efaktura_sent_at ?? now()) : null]);

        return back()->with('success', __('efaktura.saved'));
    }
}
