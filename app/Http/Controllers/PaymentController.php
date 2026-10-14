<?php

namespace App\Http\Controllers;

use App\Models\PaymentAllocation;
use App\Services\Accounting\PaymentService;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Плаќања: отворени ставки (купувачи / добавувачи) со старосна структура, историја на
 * плаќања, и ИОС — извод на отворени ставки за усогласување на салдата со партнерот.
 */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = in_array($request->get('tab'), ['customers', 'suppliers', 'history'], true) ? $request->get('tab') : 'customers';
        $asOf = $request->get('as_of', now()->toDateString());

        $items = $tab === 'history' ? collect() : $this->payments->openItems($user, $tab, $asOf, $request->integer('partner_id') ?: null);
        $byPartner = $items->groupBy('partner_id')->map(fn ($g) => [
            'partner_id' => $g->first()['partner_id'],
            'partner' => $g->first()['partner'] ?? '—',
            'open' => round($g->sum('open'), 2),
            'overdue' => round($g->where('days_overdue', '>', 0)->sum('open'), 2),
            'count' => $g->count(),
        ])->sortByDesc('open')->values();

        $buckets = collect(['current', '1_30', '31_60', '61_90', '90_plus'])
            ->mapWithKeys(fn ($b) => [$b => round($items->where('bucket', $b)->sum('open'), 2)]);

        return Inertia::render('Payments/Index', [
            'tab' => $tab,
            'asOf' => $asOf,
            'partnerId' => $request->integer('partner_id') ?: null,
            'items' => $items->values(),
            'byPartner' => $byPartner,
            'buckets' => $buckets,
            'history' => $tab === 'history'
                ? PaymentAllocation::where('user_id', $user->id)->with(['document', 'source'])->orderByDesc('date')->orderByDesc('id')->limit(200)->get()
                    ->map(fn ($a) => [
                        'id' => $a->id,
                        'date' => $a->date->toDateString(),
                        'amount' => $a->amount,
                        'kind' => $a->kind,
                        'document' => match ($a->document_type) {
                            'invoice' => __('bank.doc_invoice', ['number' => $a->document?->invoice_number]),
                            'incoming_invoice' => __('bank.doc_incoming', ['number' => $a->document?->invoice_number ?: $a->document?->supplier_name]),
                            'pdd_calculation' => 'е-ПДД ' . $a->document?->number,
                            default => '—',
                        },
                        'direction' => $a->document_type === 'invoice' ? 'in' : 'out',
                        'statement_id' => $a->source?->bank_statement_id,
                    ])
                : [],
        ]);
    }

    /** ИОС — Извод на отворени ставки за партнер на датум (двете страни: побарувања и обврски) */
    public function ios(Request $request, int $partner, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $client = $user->clients()->withTrashed()->findOrFail($partner);
        $asOf = $request->get('as_of', now()->toDateString());

        $receivable = $this->payments->openItems($user, 'customers', $asOf, $client->id);
        $payable = $this->payments->openItems($user, 'suppliers', $asOf, $client->id);

        $file = $pdf->generateViewPdf('pdf.ios', [
            'agency' => $user->agency,
            'partner' => $client,
            'asOf' => Carbon::parse($asOf)->format('d.m.Y'),
            'receivable' => $receivable,
            'payable' => $payable,
            'balance' => round($receivable->sum('open') - $payable->sum('open'), 2),
            'number' => 'ИОС ' . $client->id . '/' . Carbon::parse($asOf)->format('Y'),
        ], 'ios');

        return response()->file($file, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="IOS-' . $client->id . '.pdf"']);
    }
}
