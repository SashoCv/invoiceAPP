<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\GoodsReceipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class GoodsReceiptController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: ['create', 'store', 'edit', 'update']),
        ];
    }

    public function index(Request $request): Response
    {
        $query = $request->user()->goodsReceipts();

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->input('date_to'));
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(fn ($q) => $q->where('receipt_number', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn ($c) => $c->where('company', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")));
        }

        // Counts and value per type, over the date / search filters
        $byType = (clone $query)->toBase()->selectRaw("COALESCE(type, 'purchase') as type, COUNT(*) as cnt, SUM(total_cost) as total")
            ->groupBy(DB::raw("COALESCE(type, 'purchase')"))->get()->keyBy('type');
        $typeCounts = ['all' => (int) $byType->sum('cnt')] + collect(GoodsReceipt::TYPES)->mapWithKeys(fn ($t) => [$t => (int) ($byType[$t]->cnt ?? 0)])->all();

        if ($request->filled('type')) {
            $request->input('type') === 'purchase'
                ? $query->where(fn ($q) => $q->where('type', 'purchase')->orWhereNull('type'))
                : $query->where('type', $request->input('type'));
        }

        $totalFiltered = (clone $query)->sum('total_cost');

        $receipts = $query
            ->with(['supplier:id,name,company', 'incomingInvoice:id,invoice_number', 'invoice:id,invoice_number'])
            ->withCount('movements')
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Inventory/GoodsReceipts/Index', [
            'receipts' => $receipts,
            'totalCost' => round((float) $totalFiltered, 2),
            'typeCounts' => $typeCounts,
            'purchaseTotal' => round((float) ($byType['purchase']->total ?? 0), 2),
            'filters' => [
                'date_from' => $request->input('date_from', ''),
                'date_to' => $request->input('date_to', ''),
                'search' => $request->input('search', ''),
                'type' => $request->input('type', ''),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $articles = $request->user()->articles()
            ->where('track_inventory', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'price', 'stock_quantity']);

        return Inertia::render('Inventory/GoodsReceipts/Create', [
            'articles' => $articles,
            'invoices' => $this->returnableInvoices($request->user()),
            'suppliers' => $this->suppliers($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'type' => ['nullable', 'in:' . implode(',', GoodsReceipt::TYPES)],
            'invoice_id' => ['nullable', 'integer'],
            'dependent_costs' => ['nullable', 'numeric', 'min:0'],
            // Набавка мора да има добавувач (за картицата на добавувачот и поврзување со влезната фактура)
            'supplier_id' => ['nullable', 'required_if:type,purchase', 'integer', \Illuminate\Validation\Rule::exists('clients', 'id')->where('user_id', $request->user()->id)],
            'supplier_document' => ['nullable', 'string', 'max:100'],
            'incoming_invoice_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.article_id' => ['required', \Illuminate\Validation\Rule::exists('articles', 'id')->where('user_id', $request->user()->id)],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'items.*.cost_price' => ['required_unless:type,customer_return', 'nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'supplier_id.required_if' => __('inventory.supplier_required'),
        ]);

        $user = $request->user();

        // Generate receipt number
        $lastReceipt = $user->goodsReceipts()->orderByDesc('id')->first();
        $nextSeq = $lastReceipt ? ((int) str_replace('PR-', '', $lastReceipt->receipt_number)) + 1 : 1;
        $receiptNumber = 'PR-' . $nextSeq;

        $totalCost = 0;

        $receipt = $user->goodsReceipts()->create([
            'receipt_number' => $receiptNumber,
            'date' => $validated['date'],
            'notes' => $validated['notes'] ?? null,
            'total_cost' => 0,
        ] + $this->typeFields($validated, $user));

        foreach ($validated['items'] as $item) {
            $article = Article::where('user_id', $user->id)->findOrFail($item['article_id']);

            $taxRate = $item['tax_rate'] ?? 0;
            $subtotal = $item['quantity'] * ($item['cost_price'] ?? 0);
            $lineCost = $subtotal + $subtotal * ($taxRate / 100);
            $totalCost += $lineCost;

            $before = $article->stock_quantity;
            $article->stock_quantity += $item['quantity'];
            $article->save();

            $article->stockMovements()->create([
                'user_id' => $user->id,
                'type' => 'receipt',
                'quantity' => $item['quantity'],
                'quantity_before' => $before,
                'quantity_after' => $article->stock_quantity,
                'cost_price' => $item['cost_price'] ?? null,
                'tax_rate' => $taxRate,
                'retail_price' => $article->retailPriceWithTax(),
                'reference_type' => 'goods_receipt',
                'reference_id' => $receipt->id,
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        $receipt->update(['total_cost' => $totalCost]);

        return redirect()->route('goods-receipts.index')
            ->with('success', __('toast.goods_receipt_created'));
    }

    public function edit(Request $request, GoodsReceipt $goodsReceipt): Response
    {
        if ($goodsReceipt->user_id !== auth()->id()) {
            abort(403);
        }

        $articles = $request->user()->articles()
            ->where('track_inventory', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'price', 'stock_quantity']);

        $movements = $goodsReceipt->movements()->with('article:id,name,unit')->get();

        return Inertia::render('Inventory/GoodsReceipts/Edit', [
            'receipt' => $goodsReceipt,
            'articles' => $articles,
            'movements' => $movements,
            'invoices' => $this->returnableInvoices($request->user()),
            'suppliers' => $this->suppliers($request->user()),
        ]);
    }

    public function update(Request $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        if ($goodsReceipt->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'type' => ['nullable', 'in:' . implode(',', GoodsReceipt::TYPES)],
            'invoice_id' => ['nullable', 'integer'],
            'dependent_costs' => ['nullable', 'numeric', 'min:0'],
            // Набавка мора да има добавувач (за картицата на добавувачот и поврзување со влезната фактура)
            'supplier_id' => ['nullable', 'required_if:type,purchase', 'integer', \Illuminate\Validation\Rule::exists('clients', 'id')->where('user_id', $request->user()->id)],
            'supplier_document' => ['nullable', 'string', 'max:100'],
            'incoming_invoice_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.article_id' => ['required', \Illuminate\Validation\Rule::exists('articles', 'id')->where('user_id', $request->user()->id)],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'items.*.cost_price' => ['required_unless:type,customer_return', 'nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'supplier_id.required_if' => __('inventory.supplier_required'),
        ]);

        $user = $request->user();

        // Reverse old movements
        $oldMovements = $goodsReceipt->movements;
        // Editing keeps the retail price the goods were received at (ЕТ is kept at that price)
        $oldRetailPrices = $oldMovements->whereNotNull('retail_price')->pluck('retail_price', 'article_id')->all();
        foreach ($oldMovements as $movement) {
            $article = Article::where('user_id', $user->id)->find($movement->article_id);
            if ($article) {
                $article->stock_quantity -= $movement->quantity;
                $article->save();
            }
        }
        $goodsReceipt->movements()->delete();

        // Create new movements
        $totalCost = 0;
        foreach ($validated['items'] as $item) {
            $article = Article::where('user_id', $user->id)->findOrFail($item['article_id']);

            $taxRate = $item['tax_rate'] ?? 0;
            $subtotal = $item['quantity'] * ($item['cost_price'] ?? 0);
            $lineCost = $subtotal + $subtotal * ($taxRate / 100);
            $totalCost += $lineCost;

            $before = $article->stock_quantity;
            $article->stock_quantity += $item['quantity'];
            $article->save();

            $article->stockMovements()->create([
                'user_id' => $user->id,
                'type' => 'receipt',
                'quantity' => $item['quantity'],
                'quantity_before' => $before,
                'quantity_after' => $article->stock_quantity,
                'cost_price' => $item['cost_price'] ?? null,
                'tax_rate' => $taxRate,
                'retail_price' => $oldRetailPrices[$article->id] ?? $article->retailPriceWithTax(),
                'reference_type' => 'goods_receipt',
                'reference_id' => $goodsReceipt->id,
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        $goodsReceipt->update([
            'date' => $validated['date'],
            'notes' => $validated['notes'] ?? null,
            'total_cost' => $totalCost,
        ] + $this->typeFields($validated, $user));

        return redirect()->route('goods-receipts.show', $goodsReceipt)
            ->with('success', __('toast.goods_receipt_updated'));
    }

    public function show(GoodsReceipt $goodsReceipt): Response
    {
        if ($goodsReceipt->user_id !== auth()->id()) {
            abort(403);
        }

        $movements = $goodsReceipt->movements()->with('article:id,name,unit')->get();
        $goodsReceipt->load(['invoice:id,invoice_number', 'supplier:id,name,company', 'incomingInvoice:id,invoice_number,date']);

        return Inertia::render('Inventory/GoodsReceipts/Show', [
            'receipt' => $goodsReceipt,
            'movements' => $movements,
        ]);
    }

    /** Добавувачи и нивните влезни фактури, за поврзување со приемницата */
    private function suppliers($user): array
    {
        $incoming = \App\Models\IncomingInvoice::where('user_id', $user->id)->orderByDesc('date')->limit(500)
            ->get(['id', 'client_id', 'invoice_number', 'date', 'amount', 'supplier_name']);

        return $user->clients()->whereIn('partner_type', ['supplier', 'both'])->orderBy('company')->orderBy('name')
            ->get(['id', 'name', 'company'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->company ?: $c->name,
                'invoices' => $incoming->where('client_id', $c->id)->values()->map(fn ($i) => [
                    'id' => $i->id, 'number' => $i->invoice_number, 'date' => $i->date?->format('d.m.Y'), 'amount' => (float) $i->amount,
                ]),
            ])->all();
    }

    /**
     * Receipt type fields: зависни трошоци only on a purchase, the invoice only on a customer return.
     */
    private function typeFields(array $validated, $user): array
    {
        $type = $validated['type'] ?? 'purchase';
        $invoiceId = $type === 'customer_return' && !empty($validated['invoice_id'])
            ? $user->invoices()->whereKey($validated['invoice_id'])->value('id')
            : null;

        // Добавувач и влезна фактура (only the user's own)
        $supplierId = $type === 'purchase' && !empty($validated['supplier_id'])
            ? $user->clients()->whereKey($validated['supplier_id'])->value('id')
            : null;
        $incomingId = $type === 'purchase' && !empty($validated['incoming_invoice_id'])
            ? \App\Models\IncomingInvoice::where('user_id', $user->id)->whereKey($validated['incoming_invoice_id'])->value('id')
            : null;

        return [
            'type' => $type,
            'invoice_id' => $invoiceId,
            'dependent_costs' => $type === 'purchase' ? (float) ($validated['dependent_costs'] ?? 0) : 0,
            'supplier_id' => $supplierId,
            'supplier_document' => $type === 'purchase' ? ($validated['supplier_document'] ?? null) : null,
            'incoming_invoice_id' => $incomingId,
        ];
    }

    /**
     * Invoices a customer return can refer to (newest first).
     */
    private function returnableInvoices($user): array
    {
        return $user->invoices()
            ->where('status', '!=', 'cancelled')
            ->with('client:id,name,company')
            ->orderByDesc('issue_date')
            ->limit(300)
            ->get(['id', 'invoice_number', 'issue_date', 'client_id'])
            ->map(fn ($i) => [
                'id' => $i->id,
                'label' => $i->invoice_number . ' — ' . ($i->client->company ?? $i->client->name ?? '') . ' (' . $i->issue_date->format('d.m.Y') . ')',
            ])
            ->all();
    }
}
