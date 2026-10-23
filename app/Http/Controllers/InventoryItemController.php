<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\StockMovement;
use App\Services\PdfService;
use App\Services\StockValuationService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventoryItemController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'store', 'update', 'destroy', 'adjustStock', 'destroyMovement', 'enableTracking',
            ]),
        ];
    }

    public function index(Request $request): Response
    {
        // Articles with inventory tracking
        $itemsQuery = $this->filteredItemsQuery($request);

        $sortBy = $request->get('sort', 'name');
        $sortDir = $request->get('dir', 'asc');
        $allowedSorts = ['name', 'price', 'stock_quantity', 'created_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $itemsQuery->orderBy($sortBy, $sortDir === 'desc' ? 'desc' : 'asc');
        }

        $perPage = $request->get('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;
        $items = $itemsQuery->paginate($perPage)->withQueryString();

        // Historical stock view: override displayed quantity as of a chosen date
        $asOfDate = $this->parseAsOfDate($request);
        if ($asOfDate) {
            $map = $this->stockAsOfMap($request, $asOfDate->copy()->endOfDay());
            $items->getCollection()->transform(function (Article $item) use ($map) {
                $item->stock_quantity = (float) ($map[$item->id] ?? 0);
                return $item;
            });
        }

        // Набавна (moving average) per article, as of the chosen date — same basis as the accounting reports
        $valuationDate = ($asOfDate ?? now())->toDateString();
        $balances = app(\App\Services\StockValuationService::class)->balancesAt($request->user()->id, $valuationDate);
        $unitCost = fn (int $id) => isset($balances[$id]) && $balances[$id]['qty'] > 0 ? $balances[$id]['value'] / $balances[$id]['qty'] : null;
        $items->getCollection()->transform(function (Article $item) use ($unitCost) {
            $cost = $unitCost($item->id);
            $item->setAttribute('unit_cost', $cost !== null ? round($cost, 4) : null);
            $item->setAttribute('stock_value', $cost !== null ? round(max(0, (float) $item->stock_quantity) * $cost, 2) : null);

            return $item;
        });

        // Totals over all tracked articles (not just this page)
        $tracked = $request->user()->articles()->where('track_inventory', true)->get(['id', 'stock_quantity', 'low_stock_threshold']);
        $summary = [
            'items' => $tracked->count(),
            'value' => round($tracked->sum(fn ($a) => max(0, (float) ($asOfDate ? ($balances[$a->id]['qty'] ?? 0) : $a->stock_quantity)) * ($unitCost($a->id) ?? 0)), 2),
            'low' => $tracked->filter(fn ($a) => $a->stock_quantity > 0 && $a->stock_quantity <= $a->low_stock_threshold)->count(),
            'out' => $tracked->filter(fn ($a) => $a->stock_quantity <= 0)->count(),
        ];

        // Articles not yet tracked (for "add to warehouse" dropdown)
        $untrackedArticles = $request->user()->articles()
            ->where('track_inventory', false)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Bundles
        $bundlesQuery = $request->user()->bundles()->with('bundleItems.article');
        $bundles = $bundlesQuery->orderBy('name')->get();

        // Stock movements
        $movementsQuery = $request->user()->stockMovements()->with('article');

        if ($request->filled('movement_type')) {
            $movementsQuery->where('type', $request->movement_type);
        }
        if ($request->filled('movement_from')) {
            try {
                $from = \Carbon\Carbon::createFromFormat('Y-m-d', $request->movement_from);
                $movementsQuery->whereDate('created_at', '>=', $from);
            } catch (\Exception $e) {}
        }
        if ($request->filled('movement_to')) {
            try {
                $to = \Carbon\Carbon::createFromFormat('Y-m-d', $request->movement_to);
                $movementsQuery->whereDate('created_at', '<=', $to);
            } catch (\Exception $e) {}
        }

        $movements = $movementsQuery->orderByDesc('created_at')->limit(100)->get();

        return Inertia::render('Inventory/Index', [
            'items' => $items,
            'untrackedArticles' => $untrackedArticles,
            'bundles' => $bundles,
            'movements' => $movements,
            'summary' => $summary,
            'filters' => $request->only([
                'tab', 'search', 'stock_status', 'per_page', 'sort', 'dir',
                'movement_type', 'movement_from', 'movement_to', 'as_of_date',
            ]),
        ]);
    }

    /**
     * Build the tracked-articles query with search and stock-status filters applied.
     */
    private function filteredItemsQuery(Request $request)
    {
        $itemsQuery = $request->user()->articles()->where('track_inventory', true);

        if ($request->filled('search')) {
            $search = $request->search;
            $itemsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('stock_status')) {
            $status = $request->stock_status;
            if ($status === 'in_stock') {
                $itemsQuery->whereColumn('stock_quantity', '>', 'low_stock_threshold');
            } elseif ($status === 'low_stock') {
                $itemsQuery->where('stock_quantity', '>', 0)
                    ->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
            } elseif ($status === 'out_of_stock') {
                $itemsQuery->where('stock_quantity', '<=', 0);
            }
        }

        return $itemsQuery;
    }

    /**
     * Parse the as_of_date filter. Returns null for today/future or invalid input
     * (a "today" view uses the live stock_quantity column directly).
     */
    private function parseAsOfDate(Request $request): ?Carbon
    {
        if (!$request->filled('as_of_date')) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $request->as_of_date)->startOfDay();
        } catch (\Exception $e) {
            return null;
        }

        return $date->lt(now()->startOfDay()) ? $date : null;
    }

    /**
     * Stock quantity per article as of a cutoff datetime, reconstructed from the
     * last stock movement on or before the cutoff. Returns [article_id => quantity].
     */
    private function stockAsOfMap(Request $request, Carbon $cutoff)
    {
        $latestIds = $request->user()->stockMovements()
            ->where('created_at', '<=', $cutoff)
            ->selectRaw('MAX(id) as id')
            ->groupBy('article_id')
            ->pluck('id');

        return StockMovement::whereIn('id', $latestIds)
            ->pluck('quantity_after', 'article_id');
    }

    /**
     * Export the inventory (warehouse) list to PDF, optionally as of a past date.
     */
    public function exportPdf(Request $request, PdfService $pdfService): BinaryFileResponse
    {
        $items = $this->filteredItemsQuery($request)->orderBy('name')->get();

        $asOfDate = $this->parseAsOfDate($request);
        if ($asOfDate) {
            $map = $this->stockAsOfMap($request, $asOfDate->copy()->endOfDay());
            $items->transform(function (Article $item) use ($map) {
                $item->stock_quantity = (float) ($map[$item->id] ?? 0);
                return $item;
            });
        }

        $reportDate = $asOfDate ?? now();

        // Valued at набавна цена (moving weighted average on the report date) — same basis
        // as the accounting reports' лагер листа
        $unitCost = [];
        foreach (app(StockValuationService::class)->balancesAt($request->user()->id, $reportDate->toDateString()) as $articleId => $bal) {
            if ($bal['qty'] > 0) {
                $unitCost[$articleId] = $bal['value'] / $bal['qty'];
            }
        }

        $rows = $items->map(function (Article $item) use ($unitCost) {
            $price = round($unitCost[$item->id] ?? 0, 4);
            return [
                'code' => $item->code,
                'name' => $item->name,
                'unit' => $item->unit,
                'quantity' => (float) $item->stock_quantity,
                'price' => $price,
                'value' => round((float) $item->stock_quantity * $price, 2),
            ];
        });

        $data = [
            'agency' => $request->user()->agency,
            'reportDate' => $reportDate->format('d.m.Y'),
            'isHistorical' => $asOfDate !== null,
            'rows' => $rows,
            'totalValue' => $rows->sum('value'),
            'totalItems' => $rows->count(),
        ];

        $pdfPath = $pdfService->generateInventoryPdf($data);

        $filename = 'Lager_lista_' . $reportDate->format('Y-m-d') . '.pdf';

        return response()->download($pdfPath, $filename, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    public function show(Article $inventory): Response
    {
        $this->authorize('view', $inventory);

        $movements = $inventory->stockMovements()
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->each(fn (StockMovement $m) => $m->setAttribute('deletable', $m->isManual()));

        $valuation = app(StockValuationService::class);

        // Known набавна цена today — prefills the purchase price of manual inputs
        $avgCost = $valuation->knownUnitCost($inventory->user_id, $inventory->id, now()->toDateString());

        return Inertia::render('Inventory/Show', [
            'item' => $inventory,
            'movements' => $movements,
            'avgCost' => $avgCost,
            'card' => $this->analyticalCard($valuation, $inventory),
        ]);
    }

    /**
     * Аналитичка картица — every document that moved the article, from the very first one,
     * ordered by document date, with the running quantity and value at набавна цена
     * (the same figures the accounting reports use).
     */
    private function analyticalCard(StockValuationService $valuation, Article $article): array
    {
        $docs = $valuation->documents($article->user_id);
        $links = ['receipt' => '/goods-receipts/', 'invoice' => '/invoices/', 'shopify' => '/shopify/orders/', 'issue' => '/goods-issues/'];

        $rows = [];
        foreach ($valuation->events($article->user_id) as $e) {
            if ($e['article_id'] !== $article->id) {
                continue;
            }
            $key = $e['doc_key'];
            $in = $e['dir'] === 'in' ? $e['qty'] : 0;
            $out = $e['dir'] === 'out' ? $e['qty'] : 0;

            // One row per document (a document may carry the article on several lines)
            $last = count($rows) - 1;
            if ($last >= 0 && $rows[$last]['key'] === $key) {
                $rows[$last]['in'] += $in;
                $rows[$last]['out'] += $out;
                $rows[$last]['value_in'] += $e['dir'] === 'in' ? $e['cost_value'] : 0;
                $rows[$last]['value_out'] += $e['dir'] === 'out' ? $e['cost_value'] : 0;
                $rows[$last]['balance'] = $e['balance_qty'];
                $rows[$last]['balance_value'] = $e['balance_value'];
                continue;
            }

            $meta = $docs[$key] ?? [];
            $prefix = explode(':', $key)[0];
            $rows[] = [
                'key' => $key,
                'date' => $e['date'],
                'type' => $e['doc_type'],
                'label' => AccountingReportController::TYPE_LABELS[$e['doc_type']] ?? $e['doc_type'],
                'number' => $meta['number'] ?? null,
                'partner' => $meta['partner'] ?? null,
                'url' => isset($links[$prefix], $meta['id']) ? $links[$prefix] . $meta['id'] : null,
                'in' => $in,
                'out' => $out,
                'unit_cost' => $e['unit_cost'],
                'estimated' => (bool) $e['estimated'],
                'value_in' => $e['dir'] === 'in' ? $e['cost_value'] : 0,
                'value_out' => $e['dir'] === 'out' ? $e['cost_value'] : 0,
                'balance' => $e['balance_qty'],
                'balance_value' => $e['balance_value'],
            ];
        }

        return $rows;
    }

    /**
     * Enable inventory tracking on an article and set initial stock.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'article_id' => ['required', 'exists:articles,id'],
            'stock_quantity' => ['required', 'numeric', 'min:0'],
            'low_stock_threshold' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $article = Article::where('user_id', $request->user()->id)
            ->findOrFail($validated['article_id']);

        $this->requireCostForInput($article, (float) $validated['stock_quantity'], $validated['cost_price'] ?? null, $validated['date'] ?? null);

        $article->update([
            'track_inventory' => true,
            'stock_quantity' => $validated['stock_quantity'],
            'low_stock_threshold' => $validated['low_stock_threshold'],
        ]);

        // Create initial stock movement if there's stock
        if ($validated['stock_quantity'] > 0) {
            $article->stockMovements()->create([
                'user_id' => $request->user()->id,
                'type' => 'receipt',
                'quantity' => $validated['stock_quantity'],
                'quantity_before' => 0,
                'quantity_after' => $validated['stock_quantity'],
                'cost_price' => $validated['cost_price'] ?? null,
                'document_date' => $validated['date'] ?? now()->toDateString(),
                'reason' => 'surplus', // stock added with the article, not the company's opening stock
                'notes' => __('inventory.initial_stock'),
            ]);
        }

        return redirect()->route('inventory.index')
            ->with('success', __('toast.inventory_tracking_enabled'));
    }

    /**
     * Update stock settings for a tracked article.
     */
    public function update(Request $request, Article $inventory): RedirectResponse
    {
        $this->authorize('update', $inventory);

        $validated = $request->validate([
            'low_stock_threshold' => ['required', 'numeric', 'min:0'],
        ]);

        $inventory->update($validated);

        return redirect()->route('inventory.index')
            ->with('success', __('toast.inventory_item_updated'));
    }

    /**
     * Disable inventory tracking on an article.
     */
    public function destroy(Article $inventory): RedirectResponse
    {
        $this->authorize('update', $inventory);

        // Whatever is left goes out on record, so the stock ledger stays balanced
        $remaining = (float) $inventory->stock_quantity;
        $extra = ['reason' => 'tracking_disabled', 'document_date' => now()->toDateString()];
        if ($remaining > 0) {
            $inventory->deductStock($remaining, null, null, __('inventory.tracking_disabled_note'), $extra);
        } elseif ($remaining < 0) {
            $inventory->addStock(-$remaining, __('inventory.tracking_disabled_note'), 'adjustment', null, null, $extra);
        }

        $inventory->update([
            'track_inventory' => false,
            'stock_quantity' => 0,
        ]);

        return redirect()->route('inventory.index')
            ->with('success', __('toast.inventory_tracking_disabled'));
    }

    public function adjustStock(Request $request, Article $article): RedirectResponse
    {
        $this->authorize('update', $article);

        $validated = $request->validate([
            'type' => ['required', 'in:receipt,issue,adjustment'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string'],
            'reason' => ['nullable', 'in:' . implode(',', array_unique([...StockMovement::REASONS_IN, ...StockMovement::REASONS_OUT]))],
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();
        $change = match ($validated['type']) {
            'receipt' => (float) $validated['quantity'],
            'issue' => -(float) $validated['quantity'],
            default => (float) $validated['quantity'] - (float) $article->stock_quantity,
        };

        // Reason must fit the direction; default to вишок / кусок по попис
        $reason = $validated['reason'] ?? null;
        $allowed = $change >= 0 ? StockMovement::REASONS_IN : StockMovement::REASONS_OUT;
        if (!in_array($reason, $allowed, true)) {
            $reason = $change >= 0 ? 'surplus' : 'shortage';
        }

        $this->requireCostForInput($article, $change, $validated['cost_price'] ?? null, $date);

        $extra = [
            'reason' => $reason,
            'document_date' => $date,
            'cost_price' => $change > 0 ? ($validated['cost_price'] ?? null) : null,
        ];

        if ($validated['type'] === 'receipt') {
            $article->addStock($validated['quantity'], ($validated['notes'] ?? null), 'receipt', null, null, $extra);
        } elseif ($validated['type'] === 'issue') {
            $article->deductStock($validated['quantity'], null, null, ($validated['notes'] ?? null), $extra);
        } else {
            // Adjustment - set absolute quantity
            $before = $article->stock_quantity;
            $article->stock_quantity = $validated['quantity'];
            $article->save();

            $article->stockMovements()->create([
                'user_id' => $request->user()->id,
                'type' => 'adjustment',
                'quantity' => $change,
                'quantity_before' => $before,
                'quantity_after' => $validated['quantity'],
                'notes' => ($validated['notes'] ?? null),
            ] + $extra);
        }

        return back()->with('success', __('toast.stock_adjusted'));
    }

    /**
     * Delete a stock movement entered by hand by mistake. The article's stock goes back by
     * the movement's change, and the later movements' before/after balances follow, so the
     * history (and the stock as of a past date) stays consistent.
     */
    public function destroyMovement(Article $article, StockMovement $movement): RedirectResponse
    {
        $this->authorize('update', $article);
        abort_unless($movement->article_id === $article->id && $movement->user_id === $article->user_id, 404);

        if (!$movement->isManual()) {
            return back()->with('error', __('inventory.movement_not_deletable'));
        }

        DB::transaction(function () use ($article, $movement) {
            $article = Article::lockForUpdate()->find($article->id);
            $change = (float) $movement->quantity_after - (float) $movement->quantity_before;

            if (abs($change) > 0.0001) {
                $article->stock_quantity = (float) $article->stock_quantity - $change;
                $article->save();

                $shift = sprintf('(%.4F)', $change);
                StockMovement::where('article_id', $article->id)
                    ->where('id', '>', $movement->id)
                    ->update([
                        'quantity_before' => DB::raw("quantity_before - {$shift}"),
                        'quantity_after' => DB::raw("quantity_after - {$shift}"),
                    ]);
            }

            $movement->delete();
        });

        return back()->with('success', __('toast.stock_movement_deleted'));
    }

    /**
     * A manual input of an article that has never had a purchase cost must carry one,
     * otherwise it would enter the stock (and the accounting reports) at 0.
     */
    private function requireCostForInput(Article $article, float $change, $costPrice, ?string $date): void
    {
        if ($change <= 0 || ($costPrice !== null && (float) $costPrice > 0)) {
            return;
        }

        $known = app(StockValuationService::class)->knownUnitCost($article->user_id, $article->id, $date ?? now()->toDateString());
        if ($known === null) {
            throw ValidationException::withMessages(['cost_price' => __('inventory.purchase_price_required')]);
        }
    }
}
