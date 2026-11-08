<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use ZipArchive;

/**
 * е-Фактури: секоја фактура може да се направи е-Фактура (UBL 2.1 XML), а сите е-Фактури
 * се гледаат посебно по статус: направена → испратена → прифатена / одбиена кај УЈП.
 */
class EInvoiceController extends Controller
{
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

    public const STATUSES = ['ready', 'sent', 'accepted', 'rejected', 'cancelled'];

    /** Статус кај УЈП (шифрарник „Статуси“) → наш статус */
    public const UJP_STATUS = ['00' => 'ready', '01' => 'sent', '03' => 'accepted', '04' => 'accepted', '05' => 'rejected', '07' => 'cancelled', '09' => 'sent', '10' => 'sent', '12' => 'cancelled', '13' => 'sent'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->get('tab'), ['all', 'none', ...self::STATUSES], true) ? $request->get('tab') : 'all';

        $base = $user->invoices()->whereNotIn('status', ['cancelled', 'draft']);
        $counts = ['none' => (clone $base)->whereNull('efaktura_status')->count(), 'all' => (clone $base)->whereNotNull('efaktura_status')->count()];
        foreach (self::STATUSES as $s) {
            $counts[$s] = (clone $base)->where('efaktura_status', $s)->count();
        }

        $invoices = (clone $base)->with('client:id,name,company,tax_number')
            ->when($tab === 'all', fn ($q) => $q->whereNotNull('efaktura_status'))
            ->when($tab === 'none', fn ($q) => $q->whereNull('efaktura_status'))
            ->when(in_array($tab, self::STATUSES, true), fn ($q) => $q->where('efaktura_status', $tab))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('invoice_number', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$request->search}%")->orWhere('company', 'like', "%{$request->search}%"))))
            ->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(25, ['id', 'client_id', 'invoice_number', 'issue_date', 'total', 'currency', 'status', 'efaktura_status', 'efaktura_status_code', 'efaktura_id', 'efaktura_qr_link', 'efaktura_error', 'efaktura_sent_at'])
            ->withQueryString();

        $settings = \App\Models\EfakturaSetting::firstWhere('user_id', $user->id);

        return Inertia::render('EInvoices/Index', [
            'invoices' => $invoices,
            'tab' => $tab,
            'counts' => $counts,
            'filters' => $request->only('search'),
            'ujp' => ['ready' => (bool) $settings?->isReady(), 'environment' => $settings?->environment, 'last_sync_at' => $settings?->last_sync_at],
            'incoming' => \App\Models\IncomingInvoice::where('user_id', $user->id)->whereNotNull('efaktura_euid')->orderByDesc('date')->limit(50)
                ->get(['id', 'supplier_name', 'invoice_number', 'date', 'amount', 'currency', 'efaktura_euid', 'efaktura_status_code']),
        ]);
    }

    /** Направи е-Фактура од една или повеќе фактури */
    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $n = $request->user()->invoices()->whereIn('id', $v['ids'])->whereNotIn('status', ['cancelled', 'draft'])->whereNull('efaktura_status')
            ->get()->each(fn (Invoice $i) => $i->update(['efaktura_status' => 'ready']))->count();

        return redirect('/e-invoices?tab=ready')->with('success', __('efaktura.created', ['count' => $n]));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        // Статусот на е-Фактура испратена преку програмата доаѓа од УЈП и не се менува рачно
        if ($invoice->efaktura_status_code) {
            return back()->with('error', __('efaktura.manual_not_allowed'));
        }
        $v = $request->validate(['efaktura_status' => ['nullable', 'in:' . implode(',', self::STATUSES)], 'efaktura_id' => ['nullable', 'string', 'max:80']]);
        $invoice->update($v + [
            'efaktura_sent_at' => in_array($v['efaktura_status'] ?? null, ['sent', 'accepted', 'rejected'], true) ? ($invoice->efaktura_sent_at ?? now()) : null,
        ]);

        return back()->with('success', __('efaktura.saved'));
    }

    /** JSON на повеќе е-Фактури во еден ZIP (за преглед / рачно прикачување) */
    public function zip(Request $request)
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->get('ids'))));
        $invoices = $request->user()->invoices()->with('items.article')->whereIn('id', $ids)->get();
        abort_if($invoices->isEmpty(), 404);

        $path = storage_path('app/temp/e-fakturi-' . uniqid() . '.zip');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $builder = new \App\Services\EFaktura\EFakturaDocument();
        foreach ($invoices as $i) {
            $zip->addFromString('e-faktura-' . str_replace(['/', ' '], '-', $i->invoice_number) . '.json',
                json_encode($builder->build($i), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION));
        }
        $zip->close();

        return response()->download($path, 'e-fakturi.zip')->deleteFileAfterSend();
    }

    /** Испрати до УЈП: JSON → JWS потпис → EUID и QR линк (по една во секунда, ограничување на УЈП) */
    public function send(Request $request): RedirectResponse
    {
        $v = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['integer']]);
        try {
            $client = \App\Services\EFaktura\UjpClient::for($request->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $ok = 0;
        $errors = [];
        // Одбиена е-Фактура не се испраќа повторно со ист број: се сторнира и се издава нова
        $invoices = $request->user()->invoices()->with(['items.article', 'client', 'related', 'advances.advanceInvoice'])->whereIn('id', $v['ids'])->whereNotIn('status', ['cancelled', 'draft'])
            ->whereNull('efaktura_id')->orderBy('issue_date')->orderBy('id')->get();
        foreach ($invoices as $n => $invoice) {
            if ($n > 0) {
                usleep(1_100_000);
            }
            if ($invoice->document_type === 'storno' && !$invoice->related?->efaktura_id) {
                $errors[] = $invoice->invoice_number . ': ' . __('efaktura.storno_needs_euid');
                continue;
            }
            try {
                $r = $client->send($invoice);
                $invoice->update(['efaktura_status' => 'sent', 'efaktura_status_code' => '01', 'efaktura_id' => $r['euid'], 'efaktura_qr_link' => $r['qr_link'],
                    'efaktura_error' => null, 'efaktura_sent_at' => now()]);
                $ok++;
            } catch (\Throwable $e) {
                $invoice->update(['efaktura_status' => $invoice->efaktura_status ?? 'ready', 'efaktura_error' => mb_substr($e->getMessage(), 0, 2000)]);
                $errors[] = $invoice->invoice_number . ': ' . $e->getMessage();
            }
        }

        return back()->with($errors ? 'error' : 'success', $errors
            ? __('efaktura.sent_some', ['ok' => $ok, 'failed' => count($errors)]) . ' ' . implode(' · ', array_slice($errors, 0, 3))
            : __('efaktura.sent_ok', ['count' => $ok]));
    }

    /** Освежи ги статусите кај УЈП (прифатена / одбиена / сторнирана) */
    public function refresh(Request $request): RedirectResponse
    {
        try {
            $client = \App\Services\EFaktura\UjpClient::for($request->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $n = 0;
        foreach ($request->user()->invoices()->whereNotNull('efaktura_id')->whereIn('efaktura_status', ['sent', 'accepted'])->where('efaktura_sent_at', '>=', now()->subMonths(3))->get() as $i => $invoice) {
            if ($i > 0) {
                usleep(1_100_000);
            }
            try {
                $s = $client->currentStatus($invoice->efaktura_id);
                $code = $s['statusCode'] ?? null;
                if ($code && $code !== $invoice->efaktura_status_code) {
                    $invoice->update(['efaktura_status_code' => $code, 'efaktura_status' => self::UJP_STATUS[$code] ?? $invoice->efaktura_status]);
                    $n++;
                }
            } catch (\Throwable) {
            }
        }
        \App\Models\EfakturaSetting::where('user_id', $request->user()->id)->update(['last_sync_at' => now()]);

        return back()->with('success', __('efaktura.refreshed', ['count' => $n]));
    }

    /** JSON документот што се испраќа до УЈП (непотпишан, за преглед) */
    public function json(Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        $json = json_encode((new \App\Services\EFaktura\EFakturaDocument())->build($invoice->load('items.article')), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="e-faktura-' . str_replace(['/', ' '], '-', $invoice->invoice_number) . '.json"',
        ]);
    }

    /** PDF на е-Фактурата од УЈП */
    public function ujpPdf(Request $request, Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        abort_unless($invoice->efaktura_id, 404);
        try {
            $pdf = \App\Services\EFaktura\UjpClient::for($request->user())->pdf($invoice->efaktura_id);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="e-faktura-' . $invoice->efaktura_id . '.pdf"']);
    }

    /** Преземи ги влезните е-Фактури од УЈП во „Влезни фактури“ */
    public function importIncoming(Request $request): RedirectResponse
    {
        $v = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);
        $user = $request->user();
        try {
            $client = \App\Services\EFaktura\UjpClient::for($user);
            $euids = $client->purchaseIds($v['from'], $v['to']);
            $known = \App\Models\IncomingInvoice::where('user_id', $user->id)->whereIn('efaktura_euid', $euids)->pluck('efaktura_euid')->all();
            $new = array_values(array_diff($euids, $known));
            usleep(1_100_000);
            $payloads = $new ? $client->purchasePayloads($new) : [];
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $n = 0;
        foreach ($payloads as $p) {
            $doc = json_decode($p['payload'] ?? '', true);
            $doc = $doc['document'] ?? $doc;
            if (!$doc) {
                continue;
            }
            $seller = $doc['seller'] ?? [];
            $tin = (string) ($seller['sellerTin'] ?? '');
            $supplier = $tin ? $user->clients()->where('tax_number', 'like', "%{$tin}%")->first() : null;
            if (!$supplier && $tin) {
                $supplier = $user->clients()->create(['name' => $seller['sellerName'] ?? $tin, 'company' => $seller['sellerName'] ?? null, 'tax_number' => $tin,
                    'partner_type' => 'supplier', 'address' => trim(($seller['sellerAddress']['streetAddress'] ?? '') . ' ' . ($seller['sellerAddress']['streetNumber'] ?? '')),
                    'city' => $seller['sellerAddress']['city'] ?? null, 'postal_code' => $seller['sellerAddress']['postalCode'] ?? null]);
            } elseif ($supplier && $supplier->partner_type === 'customer') {
                $supplier->update(['partner_type' => 'both']);
            }
            $totals = $doc['docTotals'] ?? [];
            // Книжно одобрение од добавувачот ги намалува обврската и претходниот ДДВ (се чува со негативен знак)
            $type = (string) ($doc['header']['docType'] ?? '100');
            $sign = $type === '110' ? -1 : 1;
            $indicators = array_column($doc['docItems'] ?? [], 'docItemTaxIndicator');
            $reverse = (bool) array_filter($indicators, fn ($i) => str_starts_with((string) $i, 'DDV-11'));
            $related = null;
            foreach ($doc['docReferences'] ?? [] as $ref) {
                $related ??= \App\Models\IncomingInvoice::where('user_id', $user->id)->where(fn ($q) => $q->where('efaktura_euid', $ref['docNumberRef'] ?? '')->orWhere('invoice_number', $ref['docNumberRef'] ?? ''))->first();
            }
            $incoming = \App\Models\IncomingInvoice::create([
                'user_id' => $user->id, 'client_id' => $supplier?->id, 'kind' => 'expense',
                'document_type' => match ($type) { '110' => 'credit_note', '120' => 'debit_note', default => 'invoice' },
                'related_incoming_invoice_id' => $related?->id, 'vat_regime' => $reverse ? 'reverse_charge' : 'standard',
                'supplier_name' => $seller['sellerName'] ?? $tin, 'invoice_number' => $doc['header']['docNumber'] ?? null,
                'amount' => $sign * (float) ($totals['docFinalAmount'] ?? $totals['docGrossAmountR'] ?? 0),
                'currency' => $doc['docPayment']['docCurrency'] ?? 'MKD', 'date' => $doc['header']['docDate'] ?? now()->toDateString(),
                'due_date' => $doc['docPayment']['docPaymentTypeDueDate'] ?? null, 'status' => 'unpaid',
                'efaktura_euid' => $p['euid'], 'efaktura_status_code' => '01',
            ]);
            foreach ($doc['docItems'] ?? [] as $it) {
                $incoming->items()->create([
                    'description' => mb_substr((string) ($it['docItemDesc'] ?? ''), 0, 255), 'quantity' => round($sign * (float) ($it['docItemQty'] ?? 1), 2),
                    'unit_price' => (float) ($it['docItemUnitPriceWoVat'] ?? 0), 'tax_rate' => (float) ($it['docItemVat'] ?? 0),
                    'tax_amount' => $sign * (float) ($it['docItemTotalVat'] ?? 0), 'total' => $sign * (float) ($it['docItemTotalPriceWVat'] ?? 0),
                ]);
            }
            $n++;
        }

        return back()->with('success', __('efaktura.imported_incoming', ['count' => $n, 'total' => count($euids)]));
    }

    /** Прифати / одбиј влезна е-Фактура кај УЈП */
    public function decideIncoming(Request $request, \App\Models\IncomingInvoice $incoming): RedirectResponse
    {
        abort_unless($incoming->user_id === $request->user()->id && $incoming->efaktura_euid, 403);
        $v = $request->validate(['accept' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:10'], 'comment' => ['nullable', 'string', 'max:500']]);
        try {
            \App\Services\EFaktura\UjpClient::for($request->user())->acceptReject($incoming->efaktura_euid, (bool) $v['accept'], $v['reason'] ?? 'O-2', $v['comment'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $incoming->update(['efaktura_status_code' => $v['accept'] ? '03' : '05']);

        return back()->with('success', $v['accept'] ? __('efaktura.incoming_accepted') : __('efaktura.incoming_rejected'));
    }
}
