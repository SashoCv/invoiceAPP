<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\ShopifyOrder;
use App\Services\CurrencyConverter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $displayCurrency = $user->agency?->display_currency ?? 'MKD';
        $converter = new CurrencyConverter();

        // Date range filter
        $from = $request->get('from', Carbon::now()->startOfYear()->format('Y-m-d'));
        $to = $request->get('to', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();

        $totalInvoices = $user->invoices()->count();
        $paidInvoices = $user->invoices()->where('status', 'paid')->count();
        $pendingInvoices = $user->invoices()->whereIn('status', ['draft', 'sent'])->count();
        $overdueInvoices = $user->invoices()->where('status', 'overdue')->count();

        // Revenue from paid invoices
        $paidInvoiceRows = $user->invoices()->where('status', 'paid')
            ->whereBetween('issue_date', [$fromDate, $toDate])
            ->get(['total', 'currency', 'issue_date']);

        $invoiceRevenue = $paidInvoiceRows->sum(fn ($inv) =>
            $converter->convert($inv->total, $inv->currency, $displayCurrency, $inv->issue_date)
        );

        // Revenue from Shopify orders
        $shopifyOrders = ShopifyOrder::where('user_id', $user->id)
            ->whereBetween('ordered_at', \App\Services\StockValuationService::dayRange($fromDate, $toDate))
            ->get(['total_price', 'currency', 'ordered_at']);

        $shopifyRevenue = $shopifyOrders->sum(fn ($order) =>
            $converter->convert((float) $order->total_price, $order->currency, $displayCurrency, $order->ordered_at)
        );

        $totalRevenue = $invoiceRevenue + $shopifyRevenue;

        // Pending & overdue amounts
        $pendingInvoiceRows = $user->invoices()->whereIn('status', ['draft', 'sent'])
            ->get(['total', 'currency', 'issue_date']);
        $pendingAmount = $pendingInvoiceRows->sum(fn ($inv) =>
            $converter->convert($inv->total, $inv->currency, $displayCurrency, $inv->issue_date)
        );

        $overdueInvoiceRows = $user->invoices()->where('status', 'overdue')
            ->get(['total', 'currency', 'issue_date']);
        $overdueAmount = $overdueInvoiceRows->sum(fn ($inv) =>
            $converter->convert($inv->total, $inv->currency, $displayCurrency, $inv->issue_date)
        );

        // Expenses
        $expenseRows = $user->expenses()
            ->whereBetween('date', [$fromDate, $toDate])
            ->get(['amount', 'date']);
        $totalExpenses = $expenseRows->sum(fn ($exp) =>
            $converter->convert($exp->amount, 'MKD', $displayCurrency, $exp->date)
        );

        $totalClients = $user->clients()->count();

        // Monthly revenue + expenses for chart
        $monthlyData = [];
        $current = $fromDate->copy()->startOfMonth();
        $end = $toDate->copy()->startOfMonth();

        while ($current->lte($end)) {
            $monthStart = $current->copy()->startOfMonth();
            $monthEnd = $current->copy()->endOfMonth();

            // Invoice revenue
            $monthInvoices = $user->invoices()->where('status', 'paid')
                ->whereYear('issue_date', $current->year)
                ->whereMonth('issue_date', $current->month)
                ->get(['total', 'currency', 'issue_date']);

            $monthInvRevenue = $monthInvoices->sum(fn ($inv) =>
                $converter->convert($inv->total, $inv->currency, $displayCurrency, $inv->issue_date)
            );

            // Shopify revenue
            $monthShopifyOrders = ShopifyOrder::where('user_id', $user->id)
                ->whereBetween('ordered_at', \App\Services\StockValuationService::dayRange($monthStart, $monthEnd))
                ->get(['total_price', 'currency', 'ordered_at']);

            $monthShopRevenue = $monthShopifyOrders->sum(fn ($order) =>
                $converter->convert((float) $order->total_price, $order->currency, $displayCurrency, $order->ordered_at)
            );

            $revenue = $monthInvRevenue + $monthShopRevenue;

            $monthExpenses = $user->expenses()
                ->whereYear('date', $current->year)
                ->whereMonth('date', $current->month)
                ->get(['amount', 'date']);

            $expenses = $monthExpenses->sum(fn ($exp) =>
                $converter->convert($exp->amount, 'MKD', $displayCurrency, $exp->date)
            );

            $monthlyData[] = [
                'month' => $current->translatedFormat('M Y'),
                'revenue' => round($revenue, 2),
                'expenses' => round($expenses, 2),
            ];

            $current->addMonth();
        }

        // Recent invoices
        $recentInvoices = $user->invoices()->with('client')
            ->latest()
            ->take(5)
            ->get();

        $recentInvoices->each(function ($invoice) use ($converter, $displayCurrency) {
            $invoice->converted_total = round(
                $converter->convert($invoice->total, $invoice->currency, $displayCurrency, $invoice->issue_date),
                2
            );
        });

        // Invoice status distribution
        $statusDistribution = [
            'paid' => $paidInvoices,
            'pending' => $pendingInvoices,
            'overdue' => $overdueInvoices,
        ];

        return Inertia::render('Dashboard', [
            'totalInvoices' => $totalInvoices,
            'paidInvoices' => $paidInvoices,
            'pendingInvoices' => $pendingInvoices,
            'overdueInvoices' => $overdueInvoices,
            'totalRevenue' => round($totalRevenue, 2),
            'totalExpenses' => round($totalExpenses, 2),
            'pendingAmount' => round($pendingAmount, 2),
            'overdueAmount' => round($overdueAmount, 2),
            'totalClients' => $totalClients,
            'monthlyData' => $monthlyData,
            'recentInvoices' => $recentInvoices,
            'statusDistribution' => $statusDistribution,
            'displayCurrency' => $displayCurrency,
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d'),
            'obligations' => app(\App\Services\Accounting\ObligationsService::class)->for($user),
            // Прв чекор: фирма → банкарска сметка → купувач → артикл → прва издадена фактура
            'onboarding' => $this->onboarding($user),
            'vatThreshold' => $user->agency?->vat_status === 'non_payer'
                ? app(\App\Services\Accounting\VatService::class)->threshold($user)
                : null,
        ]);
    }

    /** Чек-листа за нов корисник; null кога сè е завршено (картичката не се прикажува). */
    private function onboarding($user): ?array
    {
        $agency = $user->agency;
        $steps = [
            ['key' => 'company', 'done' => (bool) ($agency?->name && $agency?->tax_number && $agency?->address), 'href' => '/settings/agency'],
            ['key' => 'bank', 'done' => $user->bankAccounts()->exists(), 'href' => '/settings/bank-accounts'],
            ['key' => 'client', 'done' => $user->clients()->exists(), 'href' => '/clients/create'],
            ['key' => 'article', 'done' => $user->articles()->exists(), 'href' => '/articles/create'],
            ['key' => 'invoice', 'done' => $user->invoices()->where('status', '!=', 'draft')->exists(), 'href' => '/invoices/create'],
        ];

        return collect($steps)->every('done') ? null : $steps;
    }
}

