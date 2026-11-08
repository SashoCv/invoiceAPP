<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientBranch;
use App\Services\Accounting\PartnerCardService;
use App\Services\PdfService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClientController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public static function middleware(): array
    {
        return [
            new Middleware('subscribed', only: [
                'create', 'store', 'edit', 'update', 'destroy',
            ]),
        ];
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = now()->toDateString();
        // Open receivable / overdue part / payable per partner, in MKD (foreign currencies follow below)
        $openInvoices = fn (bool $overdue) => DB::table('invoices')->whereColumn('invoices.client_id', 'clients.id')
            ->where('invoices.user_id', $user->id)->whereNull('invoices.deleted_at')
            ->whereNotIn('invoices.status', ['draft', 'cancelled', 'paid'])->whereRaw("COALESCE(invoices.currency, 'MKD') = 'MKD'")
            ->when($overdue, fn ($q) => $q->where('invoices.due_date', '<', $today))
            ->selectRaw('COALESCE(SUM(GREATEST(invoices.total - COALESCE(invoices.paid_amount, 0), 0)), 0)');
        $query = $user->clients()
            ->withCount('invoices')
            ->addSelect([
                'receivable' => $openInvoices(false),
                'overdue' => $openInvoices(true),
                'payable' => DB::table('incoming_invoices')->whereColumn('incoming_invoices.client_id', 'clients.id')
                    ->where('incoming_invoices.user_id', $user->id)->where('incoming_invoices.status', '!=', 'paid')
                    ->whereRaw("COALESCE(incoming_invoices.currency, 'MKD') = 'MKD'")
                    ->selectRaw('COALESCE(SUM(incoming_invoices.amount - COALESCE(incoming_invoices.paid_amount, 0)), 0)'),
                'last_invoice_at' => DB::table('invoices')->whereColumn('invoices.client_id', 'clients.id')
                    ->where('invoices.user_id', $user->id)->whereNull('invoices.deleted_at')->where('invoices.status', '!=', 'draft')
                    ->selectRaw('MAX(invoices.issue_date)'),
            ]);

        // Search by name, company, email, or tax number
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('company', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('tax_number', 'like', '%' . $search . '%');
            });
        }

        // Filter by city
        if ($request->filled('city')) {
            $query->where('city', $request->city);
        }

        // Counts per tab over the search / city filters
        $tabBase = (clone $query)->toBase();
        $tabBase->columns = null;
        $tabBase->bindings['select'] = [];
        $tabCounts = $tabBase->selectRaw("COUNT(*) as all_count,
                SUM(partner_type IN ('customer', 'both')) as customers,
                SUM(partner_type IN ('supplier', 'both')) as suppliers,
                SUM(kind = 'individual') as individuals")->first();

        // Табови: купувачи / добавувачи / физички лица
        match ($request->get('type')) {
            'customers' => $query->whereIn('partner_type', ['customer', 'both']),
            'suppliers' => $query->whereIn('partner_type', ['supplier', 'both']),
            'individuals' => $query->where('kind', 'individual'),
            default => null,
        };

        // Sorting
        $sortBy = $request->get('sort', 'company');
        $sortDir = $request->get('dir', 'asc');
        $allowedSorts = ['name', 'company', 'city', 'created_at', 'receivable', 'payable', 'last_invoice_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDir === 'desc' ? 'desc' : 'asc');
        }
        if ($sortBy === 'company') {
            $query->orderBy('name', 'asc');
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;
        $clients = $query->paginate($perPage)->withQueryString();

        $archivedCount = $request->user()->clients()->onlyTrashed()->count();

        // Open amounts in foreign currencies for the clients on this page
        $foreign = DB::table('invoices')->where('user_id', $user->id)->whereNull('deleted_at')
            ->whereIn('client_id', $clients->pluck('id'))->whereNotIn('status', ['draft', 'cancelled', 'paid'])
            ->whereRaw("COALESCE(currency, 'MKD') <> 'MKD'")
            ->selectRaw('client_id, currency, SUM(GREATEST(total - COALESCE(paid_amount, 0), 0)) as open')
            ->groupBy('client_id', 'currency')->havingRaw('open > 0.009')->get()->groupBy('client_id');
        $clients->getCollection()->transform(function ($c) use ($foreign) {
            $c->setAttribute('foreign_open', ($foreign[$c->id] ?? collect())->map(fn ($r) => ['currency' => $r->currency, 'open' => round((float) $r->open, 2)])->values());

            return $c;
        });

        // Totals over all partners (MKD)
        $totals = [
            'receivable' => round((float) DB::table('invoices')->where('user_id', $user->id)->whereNull('deleted_at')
                ->whereNotIn('status', ['draft', 'cancelled', 'paid'])->whereRaw("COALESCE(currency, 'MKD') = 'MKD'")
                ->sum(DB::raw('GREATEST(total - COALESCE(paid_amount, 0), 0)')), 2),
            'overdue' => round((float) DB::table('invoices')->where('user_id', $user->id)->whereNull('deleted_at')
                ->whereNotIn('status', ['draft', 'cancelled', 'paid'])->whereRaw("COALESCE(currency, 'MKD') = 'MKD'")
                ->where('due_date', '<', $today)->sum(DB::raw('GREATEST(total - COALESCE(paid_amount, 0), 0)')), 2),
            'payable' => round((float) DB::table('incoming_invoices')->where('user_id', $user->id)->where('status', '!=', 'paid')
                ->whereRaw("COALESCE(currency, 'MKD') = 'MKD'")->sum(DB::raw('amount - COALESCE(paid_amount, 0)')), 2),
            'debtors' => DB::table('invoices')->where('user_id', $user->id)->whereNull('deleted_at')
                ->whereNotIn('status', ['draft', 'cancelled', 'paid'])->whereRaw('total - COALESCE(paid_amount, 0) > 0.009')
                ->distinct()->count('client_id'),
        ];

        // Get unique cities for filter dropdown
        $cities = $request->user()->clients()->whereNotNull('city')->distinct()->pluck('city')->sort();

        return Inertia::render('Clients/Index', [
            'clients' => $clients,
            'archivedCount' => $archivedCount,
            'tabCounts' => array_map('intval', (array) $tabCounts),
            'totals' => $totals,
            'cities' => $cities->values()->all(),
            'filters' => $request->only(['search', 'city', 'per_page', 'sort', 'dir', 'type']),
        ]);
    }

    public function archived(Request $request): Response
    {
        $clients = $request->user()->clients()
            ->onlyTrashed()
            ->orderBy('deleted_at', 'desc')
            ->get();

        return Inertia::render('Clients/Archived', [
            'clients' => $clients,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Clients/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateClient($request);

        $client = $request->user()->clients()->create($validated);

        // Брз внес од формата за фактура/приемница: враќаме назад со ID на новиот партнер.
        if ($request->boolean('quick')) {
            return back()->with('created_client_id', $client->id)->with('success', __('toast.client_created'));
        }

        return redirect()->route('clients.index')->with('success', __('toast.client_created'));
    }

    public function show(Request $request, Client $client, PartnerCardService $cards): Response
    {
        $this->authorize('view', $client);

        $user = $request->user();
        $filters = $this->cardFilters($request, $cards, $client);

        // Статистика по валута: фактурирано, платено (од распределените уплати), должи, доспеано
        $byCurrency = $client->invoices()->whereNotIn('status', ['cancelled', 'draft'])
            ->selectRaw('currency, COUNT(*) as cnt, SUM(total) as invoiced, SUM(COALESCE(paid_amount, 0)) as paid,
                SUM(CASE WHEN due_date < ? THEN total - COALESCE(paid_amount, 0) ELSE 0 END) as overdue', [now()->toDateString()])
            ->groupBy('currency')->orderByDesc('cnt')->get()
            ->map(fn ($r) => [
                'currency' => $r->currency ?: 'MKD', 'count' => (int) $r->cnt, 'invoiced' => round((float) $r->invoiced, 2),
                'paid' => round((float) $r->paid, 2), 'unpaid' => round((float) $r->invoiced - (float) $r->paid, 2),
                'overdue' => round(max(0, (float) $r->overdue), 2),
            ])->values();
        $main = $byCurrency->first() ?? ['currency' => 'MKD', 'count' => 0, 'invoiced' => 0, 'paid' => 0, 'unpaid' => 0, 'overdue' => 0];

        // Article breakdown - group by description
        $articleBreakdown = DB::table('invoice_items')
            ->join('invoices', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->where('invoices.client_id', $client->id)
            ->whereNotIn('invoices.status', ['cancelled', 'draft'])
            ->whereNull('invoices.deleted_at')
            ->select(
                'invoice_items.description as name',
                DB::raw('SUM(invoice_items.quantity) as total_quantity'),
                DB::raw('SUM(invoice_items.total) as total_amount')
            )
            ->groupBy('invoice_items.description')
            ->orderByDesc('total_amount')
            ->get();

        return Inertia::render('Clients/Show', [
            'client' => $client,
            'stats' => [
                'total_invoiced' => $main['invoiced'], 'total_paid' => $main['paid'], 'total_unpaid' => $main['unpaid'],
                'total_overdue' => $main['overdue'], 'invoice_count' => (int) $byCurrency->sum('count'), 'currency' => $main['currency'],
                'other_currencies' => $byCurrency->slice(1)->values(),
            ],
            'articleBreakdown' => $articleBreakdown,
            'card' => $cards->build($user, $client, $filters['side'], $filters['from'], $filters['to']),
            'sides' => $cards->sides($user, $client),
            'filters' => $filters,
        ]);
    }

    /** Аналитичка картица во PDF */
    public function cardPdf(Request $request, Client $client, PartnerCardService $cards, PdfService $pdf): BinaryFileResponse
    {
        $this->authorize('view', $client);

        $user = $request->user();
        $filters = $this->cardFilters($request, $cards, $client);
        $file = $pdf->generateViewPdf('pdf.partner-card', [
            'agency' => $user->agency,
            'partner' => $client,
            'card' => $cards->build($user, $client, $filters['side'], $filters['from'], $filters['to']),
            'printed' => now()->format('d.m.Y'),
        ], 'partner_card');

        return response()->file($file, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Kartica-' . $client->id . '-' . $filters['from'] . '_' . $filters['to'] . '.pdf"',
        ]);
    }

    private function cardFilters(Request $request, PartnerCardService $cards, Client $client): array
    {
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        $from = $request->date('from')?->toDateString() ?? PartnerCardService::defaultFrom($to);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $sides = $cards->sides($request->user(), $client);
        $side = in_array($request->get('side'), ['customers', 'suppliers'], true)
            ? $request->get('side')
            : (!$sides['customers'] && $sides['suppliers'] ? 'suppliers' : 'customers');

        return ['from' => $from, 'to' => $to, 'side' => $side];
    }

    public function edit(Client $client): Response
    {
        $this->authorize('update', $client);

        $client->load('branches');

        $contracts = $client->contracts()
            ->where('user_id', auth()->id())
            ->orderBy('uploaded_at', 'desc')
            ->get();

        return Inertia::render('Clients/Edit', [
            'client' => $client,
            'contracts' => $contracts,
        ]);
    }

    public function storeBranch(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:255'],
        ]);

        $client->branches()->create($validated);

        return back()->with('success', __('toast.branch_created'));
    }

    public function destroyBranch(Client $client, ClientBranch $branch): RedirectResponse
    {
        $this->authorize('update', $client);

        if ($branch->client_id !== $client->id) {
            abort(403);
        }

        $branch->delete();

        return back()->with('success', __('toast.branch_deleted'));
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);

        $validated = $this->validateClient($request, $client);

        $client->update($validated);

        return redirect()->route('clients.index')->with('success', __('toast.client_updated'));
    }

    public function destroy(Client $client): RedirectResponse
    {
        $this->authorize('delete', $client);

        $client->delete(); // Soft delete - moves to archive

        return redirect()->route('clients.index')->with('success', __('toast.client_archived'));
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $client = $request->user()->clients()->onlyTrashed()->findOrFail($id);

        $client->restore();

        return redirect()->route('clients.archived')->with('success', __('toast.client_restored'));
    }

    public function forceDelete(Request $request, int $id): RedirectResponse
    {
        $client = $request->user()->clients()->onlyTrashed()->findOrFail($id);

        // Check if client has invoices
        if ($client->invoices()->count() > 0) {
            return back()->with('error', __('toast.client_has_invoices'));
        }

        $client->forceDelete();

        return redirect()->route('clients.archived')->with('success', __('toast.client_deleted'));
    }

    /**
     * Заеднички правила за нов и постоечки партнер.
     * Правно лице: задолжително име на фирма; физичко лице: задолжително име и презиме.
     * Домашен ЕДБ мора да има 13 цифри (со или без МК).
     */
    private function validateClient(Request $request, ?Client $client = null): array
    {
        $isForeign = $request->boolean('is_foreign');
        $isIndividual = $request->input('kind') === 'individual';

        if ($request->filled('tax_number') && ! $isForeign) {
            $edb = mb_strtoupper(preg_replace('/[\s.\-\/]/u', '', (string) $request->input('tax_number')));
            $request->merge(['tax_number' => str_replace('МК', 'MK', $edb)]);
        }

        $unique = Rule::unique('clients')->where(function ($query) use ($request) {
            return $query->where('user_id', $request->user()->id)->whereNull('deleted_at');
        });
        if ($client) {
            $unique->ignore($client->id);
        }

        $validated = $request->validate([
            'name' => [$isIndividual ? 'required' : 'nullable', 'string', 'max:255'],
            'company' => [$isIndividual ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:255'],
            'tax_number' => array_values(array_filter([
                'nullable',
                'string',
                'max:50',
                $isForeign ? null : 'regex:/^(MK)?\d{13}$/u',
                $unique,
            ])),
            'registration_number' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account' => ['nullable', 'string', 'max:50'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'additional_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'partner_type' => ['nullable', 'in:customer,supplier,both'],
            'kind' => ['nullable', 'in:company,individual'],
            'embg' => ['nullable', 'digits:13'],
            'is_foreign' => ['nullable', 'boolean'],
        ], [
            'tax_number.regex' => __('settings.tax_number_invalid'),
            'company.required' => __('clients.company_required'),
        ]);

        // Колоната name е задолжителна во базата: кај фирма без контакт лице го користиме името на фирмата.
        if (empty($validated['name'])) {
            $validated['name'] = $validated['company'];
        }
        if (empty($validated['country'])) {
            $validated['country'] = $isForeign ? null : 'Северна Македонија';
        }

        return $validated;
    }
}
