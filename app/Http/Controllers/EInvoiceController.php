<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\EFaktura\UblInvoice;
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

    public const STATUSES = ['ready', 'sent', 'accepted', 'rejected'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->get('tab'), ['all', 'none', ...self::STATUSES], true) ? $request->get('tab') : 'all';

        $base = $user->invoices()->where('status', '!=', 'cancelled');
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
            ->paginate(25, ['id', 'client_id', 'invoice_number', 'issue_date', 'total', 'currency', 'status', 'efaktura_status', 'efaktura_id', 'efaktura_sent_at'])
            ->withQueryString();

        return Inertia::render('EInvoices/Index', [
            'invoices' => $invoices,
            'tab' => $tab,
            'counts' => $counts,
            'filters' => $request->only('search'),
        ]);
    }

    /** Направи е-Фактура од една или повеќе фактури */
    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $n = $request->user()->invoices()->whereIn('id', $v['ids'])->where('status', '!=', 'cancelled')->whereNull('efaktura_status')
            ->get()->each(fn (Invoice $i) => $i->update(['efaktura_status' => 'ready']))->count();

        return redirect('/e-invoices?tab=ready')->with('success', __('efaktura.created', ['count' => $n]));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $v = $request->validate(['efaktura_status' => ['nullable', 'in:' . implode(',', self::STATUSES)], 'efaktura_id' => ['nullable', 'string', 'max:80']]);
        $invoice->update($v + [
            'efaktura_sent_at' => in_array($v['efaktura_status'] ?? null, ['sent', 'accepted', 'rejected'], true) ? ($invoice->efaktura_sent_at ?? now()) : null,
        ]);

        return back()->with('success', __('efaktura.saved'));
    }

    /** XML на повеќе е-Фактури во еден ZIP */
    public function zip(Request $request, UblInvoice $ubl)
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->get('ids'))));
        $invoices = $request->user()->invoices()->whereIn('id', $ids)->get();
        abort_if($invoices->isEmpty(), 404);

        $path = storage_path('app/temp/e-fakturi-' . uniqid() . '.zip');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($invoices as $i) {
            $zip->addFromString('e-faktura-' . str_replace(['/', ' '], '-', $i->invoice_number) . '.xml', $ubl->build($i));
        }
        $zip->close();

        return response()->download($path, 'e-fakturi.zip')->deleteFileAfterSend();
    }
}
