<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BundleController;
use App\Http\Controllers\InventoryItemController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientContractController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\ProformaInvoiceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\ProfitabilityController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Settings\AgencyController;
use App\Http\Controllers\Settings\BankAccountController;
use App\Http\Controllers\Settings\TemplateController;
use App\Http\Controllers\BankTransactionController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\Settings\ShopifyController;
use App\Http\Controllers\ShopifyOrderController;
use App\Http\Controllers\ShopifyProfitabilityController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/language/{locale}', [LanguageController::class, 'switch'])->name('language.switch');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    // Old profile routes (keep for compatibility)
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Settings routes
    Route::get('/settings', function () {
        return redirect('/settings/profile');
    })->name('settings');

    Route::prefix('settings')->name('settings.')->group(function () {
        // Profile
        Route::get('/profile', function () {
            return \Inertia\Inertia::render('Settings/Profile', [
                'user' => auth()->user(),
            ]);
        })->name('profile');

        // Agency
        Route::get('/agency', [AgencyController::class, 'edit'])->name('agency');
        Route::put('/agency', [AgencyController::class, 'update'])->name('agency.update');

        // е-Фактура (УЈП)
        Route::get('/efaktura', [\App\Http\Controllers\Settings\EfakturaSettingsController::class, 'edit'])->name('efaktura');
        Route::post('/efaktura', [\App\Http\Controllers\Settings\EfakturaSettingsController::class, 'update'])->middleware('subscribed')->name('efaktura.update');
        Route::post('/efaktura/test', [\App\Http\Controllers\Settings\EfakturaSettingsController::class, 'test'])->name('efaktura.test');

        // Пристап за сметководител
        Route::get('/access', [\App\Http\Controllers\Settings\AccessController::class, 'index'])->name('access');
        Route::post('/access', [\App\Http\Controllers\Settings\AccessController::class, 'store'])->name('access.store');
        Route::delete('/access/{access}', [\App\Http\Controllers\Settings\AccessController::class, 'destroy'])->name('access.destroy');

        // ДДВ и даноци
        Route::get('/tax', [\App\Http\Controllers\Settings\TaxSettingsController::class, 'edit'])->name('tax');
        Route::put('/tax', [\App\Http\Controllers\Settings\TaxSettingsController::class, 'update'])->name('tax.update');
        Route::post('/tax/register', [\App\Http\Controllers\Settings\TaxSettingsController::class, 'register'])->name('tax.register');
        Route::post('/tax/checklist', [\App\Http\Controllers\Settings\TaxSettingsController::class, 'checklist'])->name('tax.checklist');
        Route::get('/tax/ddv-01', [\App\Http\Controllers\Settings\TaxSettingsController::class, 'ddv01'])->name('tax.ddv01');

        // Bank Accounts
        Route::get('/bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts');
        Route::post('/bank-accounts', [BankAccountController::class, 'store'])->name('bank-accounts.store');
        Route::put('/bank-accounts/{bankAccount}', [BankAccountController::class, 'update'])->name('bank-accounts.update');
        Route::delete('/bank-accounts/{bankAccount}', [BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');

        // Templates
        Route::get('/templates', [TemplateController::class, 'index'])->name('templates');
        Route::get('/templates/preview', [TemplateController::class, 'preview'])->name('templates.preview');
        Route::put('/templates', [TemplateController::class, 'update'])->name('templates.update');

        // Shopify (пакет „Бизнис“)
        Route::middleware('business')->group(function () {
            Route::get('/shopify', [ShopifyController::class, 'index'])->name('shopify');
            Route::post('/shopify/connect', [ShopifyController::class, 'connect'])->name('shopify.connect');
            Route::post('/shopify/disconnect', [ShopifyController::class, 'disconnect'])->name('shopify.disconnect');
            Route::post('/shopify/reauthorize', [ShopifyController::class, 'reauthorize'])->name('shopify.reauthorize');
            Route::post('/shopify/apply-mappings', [ShopifyController::class, 'applyMappings'])->name('shopify.apply-mappings');
            Route::get('/shopify/products', [ShopifyController::class, 'fetchProducts'])->name('shopify.products');
            Route::post('/shopify/mappings', [ShopifyController::class, 'saveMapping'])->name('shopify.mappings.store');
            Route::delete('/shopify/mappings/{mapping}', [ShopifyController::class, 'deleteMapping'])->name('shopify.mappings.destroy');
            Route::post('/shopify/auto-match', [ShopifyController::class, 'autoMatch'])->name('shopify.auto-match');
            Route::post('/shopify/sync', [ShopifyController::class, 'syncOrders'])->name('shopify.sync');
            Route::get('/shopify/callback', [ShopifyController::class, 'callback'])->name('shopify.callback');
        });
    });

    // Redirect old profile.edit to new settings
    Route::get('/profile', function () {
        return redirect()->route('settings.profile');
    })->name('profile.edit');

    // Clients
    Route::get('clients/archived', [ClientController::class, 'archived'])->name('clients.archived');
    Route::post('clients/{id}/restore', [ClientController::class, 'restore'])->name('clients.restore');
    Route::delete('clients/{id}/force-delete', [ClientController::class, 'forceDelete'])->name('clients.force-delete');
    Route::get('clients/{client}/card.pdf', [ClientController::class, 'cardPdf'])->name('clients.card.pdf');
    Route::resource('clients', ClientController::class);
    Route::post('clients/{client}/branches', [ClientController::class, 'storeBranch'])->name('clients.branches.store');
    Route::delete('clients/{client}/branches/{branch}', [ClientController::class, 'destroyBranch'])->name('clients.branches.destroy');

    // Articles
    Route::resource('articles', ArticleController::class)->except(['show']);

    // Пакет „Бизнис“: магацин, Shopify и извештаи (без него, страница со опис на пакетот)
    Route::middleware('business')->group(function () {
        // Inventory
        Route::get('warehouse', [\App\Http\Controllers\WarehouseDashboardController::class, 'index'])->name('warehouse.dashboard');
        Route::get('profitability', [ProfitabilityController::class, 'index'])->name('profitability');

        // Trade ledger (Образец ЕТ — Евиденција во трговија)
        Route::get('trade-ledger', [\App\Http\Controllers\TradeLedgerController::class, 'index'])->name('trade-ledger.index');
        Route::get('trade-ledger/pdf', [\App\Http\Controllers\TradeLedgerController::class, 'exportPdf'])->name('trade-ledger.pdf');
        Route::get('trade-ledger/leveling/{date}', [\App\Http\Controllers\TradeLedgerController::class, 'levelingPdf'])->where('date', '\d{4}-\d{2}-\d{2}')->name('trade-ledger.leveling');
        // Daily financial report (дневна продажба на артикли — ЕТ / МЕГТ)
        Route::get('daily-financial-report', [\App\Http\Controllers\DailyFinancialReportController::class, 'index'])->name('daily-financial-report.index');
        Route::get('daily-financial-report/pdf', [\App\Http\Controllers\DailyFinancialReportController::class, 'exportPdf'])->name('daily-financial-report.pdf');

        Route::get('accounting-reports', [\App\Http\Controllers\AccountingReportController::class, 'index'])->name('accounting-reports.index');
        Route::get('accounting-reports/pdf', [\App\Http\Controllers\AccountingReportController::class, 'exportPdf'])->name('accounting-reports.pdf');
        Route::get('accounting-reports/csv', [\App\Http\Controllers\AccountingReportController::class, 'exportCsv'])->name('accounting-reports.csv');
        Route::get('accounting-reports/metg/{article}', [\App\Http\Controllers\AccountingReportController::class, 'metgPdf'])->whereNumber('article')->name('accounting-reports.metg');
        Route::post('accounting-reports/manual-costs', [\App\Http\Controllers\AccountingReportController::class, 'updateManualCosts'])->middleware('subscribed')->name('accounting-reports.manual-costs');

        Route::post('trade-ledger/reports', [\App\Http\Controllers\TradeLedgerController::class, 'storeReport'])->name('trade-ledger.reports.store');
        Route::put('trade-ledger/reports/{dailyFiscalReport}', [\App\Http\Controllers\TradeLedgerController::class, 'updateReport'])->name('trade-ledger.reports.update');
        Route::delete('trade-ledger/reports/{dailyFiscalReport}', [\App\Http\Controllers\TradeLedgerController::class, 'destroyReport'])->name('trade-ledger.reports.destroy');

        // Shopify
        Route::get('shopify/profitability', [ShopifyProfitabilityController::class, 'index'])->name('shopify.profitability');
        Route::get('shopify/payment-check', [\App\Http\Controllers\ShopifyPaymentAuditController::class, 'index'])->name('shopify.payment-check');
        Route::post('shopify/payment-check/import-all', [\App\Http\Controllers\ShopifyPaymentAuditController::class, 'importAll'])->middleware('subscribed')->name('shopify.payment-check.import-all');
        Route::post('shopify/payment-check/import/{shopifyOrderId}', [\App\Http\Controllers\ShopifyPaymentAuditController::class, 'import'])->whereNumber('shopifyOrderId')->middleware('subscribed')->name('shopify.payment-check.import');
        Route::get('shopify/orders', [ShopifyOrderController::class, 'index'])->name('shopify.orders.index');
        Route::get('shopify/orders/pending', [ShopifyOrderController::class, 'pending'])->name('shopify.orders.pending');
        Route::get('shopify/orders/{shopifyOrder}', [ShopifyOrderController::class, 'show'])->name('shopify.orders.show');
        Route::post('inventory/{article}/adjust-stock', [InventoryItemController::class, 'adjustStock'])->name('inventory.adjust-stock');
        Route::delete('inventory/{article}/movements/{movement}', [InventoryItemController::class, 'destroyMovement'])->name('inventory.movements.destroy');
        Route::get('inventory/export/pdf', [InventoryItemController::class, 'exportPdf'])->name('inventory.export.pdf');
        Route::resource('inventory', InventoryItemController::class)->except(['create', 'edit']);
        Route::get('goods-receipts/export/csv', [ExportController::class, 'exportGoodsReceipts'])->name('goods-receipts.export.csv');
        Route::get('goods-receipts/{goodsReceipt}/pdf', [PdfController::class, 'goodsReceipt'])->name('goods-receipts.pdf');
        Route::get('goods-receipts/{goodsReceipt}/plt', [PdfController::class, 'goodsReceiptPlt'])->name('goods-receipts.plt');
        Route::get('goods-receipts/{goodsReceipt}/pdf/preview', [PdfController::class, 'goodsReceiptPreview'])->name('goods-receipts.pdf.preview');
        Route::resource('goods-receipts', \App\Http\Controllers\GoodsReceiptController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
        Route::get('goods-issues/{goodsIssue}/pdf', [PdfController::class, 'goodsIssue'])->name('goods-issues.pdf');
        Route::get('goods-issues/{goodsIssue}/pdf/preview', [PdfController::class, 'goodsIssuePreview'])->name('goods-issues.pdf.preview');
        Route::resource('goods-issues', \App\Http\Controllers\GoodsIssueController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
        Route::get('purchase-prices', [\App\Http\Controllers\PurchasePriceController::class, 'index'])->name('purchase-prices.index');
        Route::get('purchase-prices/export', [\App\Http\Controllers\PurchasePriceController::class, 'export'])->name('purchase-prices.export');

        // Bundles
        Route::resource('bundles', BundleController::class)->except(['index', 'show']);
    });

    // Expenses
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::post('expenses/categories', [ExpenseController::class, 'storeCategory'])->name('expenses.categories.store');
    Route::put('expenses/categories/{expenseCategory}', [ExpenseController::class, 'updateCategory'])->name('expenses.categories.update');
    Route::delete('expenses/categories/{expenseCategory}', [ExpenseController::class, 'destroyCategory'])->name('expenses.categories.destroy');
    Route::post('expenses/recurring', [ExpenseController::class, 'storeRecurring'])->name('expenses.recurring.store');
    Route::put('expenses/recurring/{recurringExpense}', [ExpenseController::class, 'updateRecurring'])->name('expenses.recurring.update');
    Route::delete('expenses/recurring/{recurringExpense}', [ExpenseController::class, 'destroyRecurring'])->name('expenses.recurring.destroy');
    Route::post('expenses/recurring/{recurringExpense}/toggle', [ExpenseController::class, 'toggleRecurring'])->name('expenses.recurring.toggle');
    Route::post('expenses/incoming', [ExpenseController::class, 'storeIncoming'])->name('expenses.incoming.store');
    Route::put('expenses/incoming/{incomingInvoice}', [ExpenseController::class, 'updateIncoming'])->name('expenses.incoming.update');
    Route::delete('expenses/incoming/{incomingInvoice}', [ExpenseController::class, 'destroyIncoming'])->name('expenses.incoming.destroy');
    Route::post('expenses/incoming/{incomingInvoice}/toggle-status', [ExpenseController::class, 'toggleIncomingStatus'])->name('expenses.incoming.toggle-status');

    // Bank Transactions (пакет „Бизнис“)
    Route::middleware('business')->group(function () {
        Route::get('bank-transactions/export/csv', [ExportController::class, 'exportBankTransactions'])->name('bank-transactions.export.csv');
        Route::get('bank-transactions', [BankTransactionController::class, 'index'])->name('bank-transactions.index');
        Route::post('bank-transactions', [BankTransactionController::class, 'store'])->name('bank-transactions.store');
        Route::put('bank-transactions/{bankTransaction}', [BankTransactionController::class, 'update'])->name('bank-transactions.update');
        Route::delete('bank-transactions/{bankTransaction}', [BankTransactionController::class, 'destroy'])->name('bank-transactions.destroy');
    });

    // CSV Exports
    Route::get('invoices/export/csv', [ExportController::class, 'exportInvoices'])->name('invoices.export.csv');
    Route::get('expenses/export/csv', [ExportController::class, 'exportExpenses'])->name('expenses.export.csv');
    Route::get('expenses/export/recurring/csv', [ExportController::class, 'exportRecurringExpenses'])->name('expenses.export.recurring.csv');
    Route::get('expenses/export/incoming/csv', [ExportController::class, 'exportIncomingInvoices'])->name('expenses.export.incoming.csv');
    Route::get('clients/export/csv', [ExportController::class, 'exportClients'])->name('clients.export.csv');

    // Invoices
    Route::get('invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
    Route::get('invoices/{invoice}/pdf', [PdfController::class, 'invoice'])->name('invoices.pdf');
    Route::get('invoices/{invoice}/pdf/preview', [PdfController::class, 'invoicePreview'])->name('invoices.pdf.preview');
    Route::get('invoices/{invoice}/output-calculation', [PdfController::class, 'outputCalculation'])->name('invoices.output-calculation');
    Route::get('invoices/{invoice}/output-calculation/preview', [PdfController::class, 'outputCalculationPreview'])->name('invoices.output-calculation.preview');
    Route::post('invoices/{id}/restore', [InvoiceController::class, 'restore'])->name('invoices.restore');
    Route::delete('invoices/{id}/force-delete', [InvoiceController::class, 'forceDelete'])->name('invoices.force-delete');
    // е-Фактури
    Route::get('e-invoices', [\App\Http\Controllers\EInvoiceController::class, 'index'])->name('e-invoices.index');
    Route::post('e-invoices', [\App\Http\Controllers\EInvoiceController::class, 'store'])->middleware('subscribed')->name('e-invoices.store');
    Route::put('e-invoices/{invoice}', [\App\Http\Controllers\EInvoiceController::class, 'update'])->middleware('subscribed')->name('e-invoices.update');
    Route::get('e-invoices/zip', [\App\Http\Controllers\EInvoiceController::class, 'zip'])->name('e-invoices.zip');
    Route::post('e-invoices/send', [\App\Http\Controllers\EInvoiceController::class, 'send'])->middleware('subscribed')->name('e-invoices.send');
    Route::post('e-invoices/refresh', [\App\Http\Controllers\EInvoiceController::class, 'refresh'])->name('e-invoices.refresh');
    Route::post('e-invoices/incoming', [\App\Http\Controllers\EInvoiceController::class, 'importIncoming'])->middleware('subscribed')->name('e-invoices.incoming');
    Route::post('e-invoices/incoming/{incoming}', [\App\Http\Controllers\EInvoiceController::class, 'decideIncoming'])->middleware('subscribed')->name('e-invoices.incoming.decide');
    Route::get('invoices/{invoice}/efaktura.json', [\App\Http\Controllers\EInvoiceController::class, 'json'])->name('invoices.efaktura-json');
    Route::get('invoices/{invoice}/efaktura.pdf', [\App\Http\Controllers\EInvoiceController::class, 'ujpPdf'])->name('invoices.efaktura-pdf');
    Route::post('invoices/{invoice}/efaktura', [InvoiceController::class, 'efaktura'])->name('invoices.efaktura');
    Route::patch('invoices/{invoice}/status', [InvoiceController::class, 'updateStatus'])->name('invoices.update-status');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/revert-to-draft', [InvoiceController::class, 'revertToDraft'])->name('invoices.revert-to-draft');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->name('invoices.record-payment');
    Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    // Документи кон фактура: сторно, книжно одобрение / задолжение, авансна фактура
    Route::post('invoices/{invoice}/storno', [InvoiceController::class, 'storno'])->name('invoices.storno');
    Route::get('invoice-notes/create', [InvoiceController::class, 'createNote'])->name('invoice-notes.create');
    Route::post('invoice-notes', [InvoiceController::class, 'storeNote'])->name('invoice-notes.store');
    Route::get('advance-invoices/create', [InvoiceController::class, 'createAdvance'])->name('advance-invoices.create');
    Route::post('advance-invoices', [InvoiceController::class, 'storeAdvance'])->name('advance-invoices.store');
    Route::resource('invoices', InvoiceController::class);

    // Proforma Invoices
    Route::get('proforma-invoices/{proformaInvoice}/duplicate', [ProformaInvoiceController::class, 'duplicate'])->name('proforma-invoices.duplicate');
    Route::get('proforma-invoices/{proformaInvoice}/pdf', [PdfController::class, 'proforma'])->name('proforma-invoices.pdf');
    Route::get('proforma-invoices/{proformaInvoice}/pdf/preview', [PdfController::class, 'proformaPreview'])->name('proforma-invoices.pdf.preview');
    Route::post('proforma-invoices/{proformaInvoice}/convert', [ProformaInvoiceController::class, 'convertToInvoice'])->name('proforma-invoices.convert');
    Route::post('proforma-invoices/{id}/restore', [ProformaInvoiceController::class, 'restore'])->name('proforma-invoices.restore');
    Route::delete('proforma-invoices/{id}/force-delete', [ProformaInvoiceController::class, 'forceDelete'])->name('proforma-invoices.force-delete');
    Route::patch('proforma-invoices/{proformaInvoice}/status', [ProformaInvoiceController::class, 'updateStatus'])->name('proforma-invoices.update-status');
    Route::post('proforma-invoices/{proformaInvoice}/send', [ProformaInvoiceController::class, 'send'])->name('proforma-invoices.send');
    Route::resource('proforma-invoices', ProformaInvoiceController::class);

    // Offers
    Route::get('offers/{offer}/duplicate', [OfferController::class, 'duplicate'])->name('offers.duplicate');
    Route::get('offers/{offer}/pdf', [PdfController::class, 'offer'])->name('offers.pdf');
    Route::get('offers/{offer}/pdf/preview', [PdfController::class, 'offerPreview'])->name('offers.pdf.preview');
    Route::post('offers/{offer}/accept', [OfferController::class, 'accept'])->name('offers.accept');
    Route::post('offers/{offer}/reject', [OfferController::class, 'reject'])->name('offers.reject');
    Route::post('offers/{offer}/convert', [OfferController::class, 'convertToInvoice'])->name('offers.convert');
    Route::post('offers/{id}/restore', [OfferController::class, 'restore'])->name('offers.restore');
    Route::delete('offers/{id}/force-delete', [OfferController::class, 'forceDelete'])->name('offers.force-delete');
    Route::patch('offers/{offer}/status', [OfferController::class, 'updateStatus'])->name('offers.update-status');
    Route::post('offers/{offer}/send', [OfferController::class, 'send'])->name('offers.send');
    Route::resource('offers', OfferController::class);

    // Currency converter
    Route::post('currency/convert', [\App\Http\Controllers\CurrencyController::class, 'convert'])->name('currency.convert');

    // Client Contracts
    Route::get('clients/{client}/contracts', [ClientContractController::class, 'index'])->name('clients.contracts.index');
    Route::post('clients/{client}/contracts', [ClientContractController::class, 'store'])->name('clients.contracts.store');
    Route::get('contracts/{contract}/download', [ClientContractController::class, 'download'])->name('contracts.download');
    Route::delete('contracts/{contract}', [ClientContractController::class, 'destroy'])->name('contracts.destroy');

    // Billing
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');

    // Префрлање меѓу фирми (сметководител)
    Route::post('company/switch/{owner}', [\App\Http\Controllers\Settings\AccessController::class, 'switch'])->whereNumber('owner')->name('company.switch');
    Route::post('company/back', [\App\Http\Controllers\Settings\AccessController::class, 'back'])->name('company.back');

    // Пакет „Сметководство“
    Route::get('package/business', [\App\Http\Controllers\Accounting\PackageController::class, 'business'])->name('package.business');
    Route::get('accounting/package', [\App\Http\Controllers\Accounting\PackageController::class, 'show'])->name('accounting.package');
    Route::middleware('accounting')->prefix('accounting')->name('accounting.')->group(function () {
        // Плати и исплати: договори на дело, е-ПДД пресметки
        Route::controller(\App\Http\Controllers\Accounting\PayrollController::class)->prefix('payroll')->name('payroll.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('contracts', 'storeContract')->name('contracts.store');
            Route::post('contracts/from-statement/{statement}', 'storeFromStatement')->name('contracts.from-statement');
            Route::put('contracts/{contract}', 'updateContract')->name('contracts.update');
            Route::delete('contracts/{contract}', 'destroyContract')->name('contracts.destroy');
            Route::get('contracts/{contract}/pdf', 'contractPdf')->name('contracts.pdf');
            Route::post('calculations', 'storeCalculation')->name('calculations.store');
            Route::get('calculations/{calculation}', 'showCalculation')->name('calculations.show');
            Route::put('calculations/{calculation}', 'updateCalculation')->name('calculations.update');
            Route::delete('calculations/{calculation}', 'destroyCalculation')->name('calculations.destroy');
            Route::post('calculations/{calculation}/recap', 'uploadRecap')->name('calculations.recap.upload');
            Route::get('calculations/{calculation}/recap', 'recap')->name('calculations.recap');
            Route::get('calculations/{calculation}/csv', 'calculationCsv')->name('calculations.csv');
            Route::post('employees', 'storeEmployee')->name('employees.store');
            Route::put('employees/{employee}', 'updateEmployee')->name('employees.update');
            Route::post('runs', 'storeRun')->name('runs.store');
            Route::get('runs/{run}', 'showRun')->name('runs.show');
            Route::put('runs/{run}', 'updateRun')->name('runs.update');
            Route::delete('runs/{run}', 'destroyRun')->name('runs.destroy');
            Route::put('runs/{run}/items/{item}', 'updateRunItem')->name('runs.items.update');
            Route::get('runs/{run}/csv', 'runCsv')->name('runs.csv');
            Route::get('runs/{run}/payslips', 'payslips')->name('runs.payslips');
        });

        // Деловни книги
        Route::controller(\App\Http\Controllers\Accounting\BooksController::class)->group(function () {
            Route::get('journal', 'journal')->name('journal');
            Route::post('journal', 'storeEntry')->name('journal.store');
            Route::delete('journal/{entry}', 'destroyEntry')->name('journal.destroy');
            Route::get('ledger', 'ledger')->name('ledger');
            Route::get('trial-balance', 'trialBalance')->name('trial-balance');
            Route::get('books-export/{report}', 'export')->name('books.export');
            Route::get('chart', 'chart')->name('chart');
            Route::post('chart/accounts', 'storeAccount')->name('chart.accounts.store');
            Route::put('chart/settings', 'updateSettings')->name('chart.settings');
            Route::post('repost', 'repost')->name('repost');
            Route::get('audit', 'audit')->name('audit');
            Route::post('journal/opening', 'importOpening')->name('journal.opening');
        });

        // ДДВ: КИФ / КУФ / ДДВ-04
        Route::controller(\App\Http\Controllers\Accounting\VatController::class)->prefix('vat')->name('vat.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('save', 'save')->name('save');
            Route::post('submit', 'submit')->name('submit');
            Route::post('reopen', 'reopen')->name('reopen');
            Route::get('pdf', 'pdf')->name('pdf');
            Route::get('xls', 'xls')->name('xls');
        });

        // Места на трошок
        Route::get('cost-centers', [\App\Http\Controllers\Accounting\CostCenterController::class, 'index'])->name('cost-centers.index');
        Route::post('cost-centers', [\App\Http\Controllers\Accounting\CostCenterController::class, 'store'])->name('cost-centers.store');
        Route::put('cost-centers/{costCenter}', [\App\Http\Controllers\Accounting\CostCenterController::class, 'update'])->name('cost-centers.update');
        Route::delete('cost-centers/{costCenter}', [\App\Http\Controllers\Accounting\CostCenterController::class, 'destroy'])->name('cost-centers.destroy');

        // Патни налози
        Route::controller(\App\Http\Controllers\Accounting\TravelOrderController::class)->prefix('travel')->name('travel.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('settings', 'settings')->name('settings');
            Route::put('{order}', 'update')->name('update');
            Route::delete('{order}', 'destroy')->name('destroy');
            Route::post('{order}/settle', 'settle')->name('settle');
            Route::post('{order}/cash', 'cash')->name('cash');
            Route::get('{order}/pdf', 'pdf')->name('pdf');
        });

        // Картички: провизија и порамнување на 127
        Route::get('cards', [\App\Http\Controllers\Accounting\CardController::class, 'index'])->name('cards.index');
        Route::put('cards/settings', [\App\Http\Controllers\Accounting\CardController::class, 'settings'])->name('cards.settings');
        Route::post('cards/adjust', [\App\Http\Controllers\Accounting\CardController::class, 'adjust'])->name('cards.adjust');

        // Основни средства
        Route::get('assets', [\App\Http\Controllers\Accounting\AssetController::class, 'index'])->name('assets.index');
        Route::post('assets', [\App\Http\Controllers\Accounting\AssetController::class, 'store'])->name('assets.store');
        Route::put('assets/{asset}', [\App\Http\Controllers\Accounting\AssetController::class, 'update'])->name('assets.update');
        Route::delete('assets/{asset}', [\App\Http\Controllers\Accounting\AssetController::class, 'destroy'])->name('assets.destroy');

        // Затворање на година, попис, годишна сметка, архива
        Route::controller(\App\Http\Controllers\Accounting\YearEndController::class)->group(function () {
            Route::get('year-end', 'index')->name('year-end');
            Route::post('year-end/fx', 'postFx')->name('year-end.fx');
            Route::post('year-end/tax', 'saveTax')->name('year-end.tax');
            Route::post('year-end/close', 'close')->name('year-end.close');
            Route::post('year-end/reopen', 'reopen')->name('year-end.reopen');
            Route::get('year-end/stock-count', 'stockCount')->name('year-end.stock-count');
            Route::post('year-end/stock-count', 'saveStockCount')->name('year-end.stock-count.save');
            Route::get('year-end/stock-count/pdf', 'stockCountPdf')->name('year-end.stock-count.pdf');
            Route::get('year-end/archive', 'archive')->name('year-end.archive');
            Route::get('annual', 'annual')->name('annual');
            Route::get('annual/pdf', 'annualPdf')->name('annual.pdf');
        });
    });
    // Плаќања: отворени ставки, историја, ИОС
    Route::get('payments', [\App\Http\Controllers\PaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/ios/{partner}', [\App\Http\Controllers\PaymentController::class, 'ios'])->whereNumber('partner')->name('payments.ios');

    // Изводи: увоз, автоматско поврзување, распределба (пакет „Бизнис“)
    Route::controller(\App\Http\Controllers\BankStatementController::class)->middleware('business')->group(function () {
        Route::get('bank-statements', 'index')->name('bank-statements.index');
        Route::post('bank-statements/preview', 'preview')->name('bank-statements.preview');
        Route::post('bank-statements/import', 'import')->name('bank-statements.import');
        Route::get('bank-statements/{bankStatement}', 'show')->name('bank-statements.show');
        Route::put('bank-statements/{bankStatement}', 'update')->name('bank-statements.update');
        Route::delete('bank-statements/{bankStatement}', 'destroy')->name('bank-statements.destroy');
        Route::post('bank-statements/{bankStatement}/rematch', 'rematch')->name('bank-statements.rematch');
        Route::get('bank-transactions/{transaction}/open-documents', 'openDocuments')->name('bank-transactions.open-documents');
        Route::post('bank-transactions/{transaction}/allocate', 'allocate')->name('bank-transactions.allocate');
        Route::post('bank-transactions/{transaction}/confirm', 'confirm')->name('bank-transactions.confirm');
        Route::post('bank-transactions/{transaction}/status', 'setStatus')->name('bank-transactions.status');
        Route::post('bank-statements/{bankStatement}/pdd', 'pddFromStatement')->name('bank-statements.pdd');
        Route::post('bank-transactions/{transaction}/document', 'uploadDocument')->name('bank-transactions.document.upload');
        Route::get('bank-transactions/{transaction}/document', 'document')->name('bank-transactions.document');
        Route::delete('bank-transactions/{transaction}/document', 'removeDocument')->name('bank-transactions.document.remove');
        Route::delete('payment-allocations/{allocation}', 'unallocate')->name('payment-allocations.destroy');
    });
    // Благајна
    Route::controller(\App\Http\Controllers\Accounting\CashController::class)->middleware('accounting')->prefix('cash')->name('cash.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('{entry}', 'destroy')->name('destroy');
        Route::put('settings', 'settings')->name('settings');
        Route::get('journal', 'journal')->name('journal');
        Route::get('{entry}/slip', 'slip')->name('slip');
    });
});

// Admin routes
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('/users/calendar', [AdminUserController::class, 'calendar'])->name('users.calendar');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/extend', [AdminUserController::class, 'extend'])->name('users.extend');
    Route::post('/users/{user}/revoke', [AdminUserController::class, 'revoke'])->name('users.revoke');
    Route::post('/users/{user}/plan', [AdminUserController::class, 'setPlan'])->name('users.plan');
    Route::post('/users/{user}/toggle-admin', [AdminUserController::class, 'toggleAdmin'])->name('users.toggle-admin');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    Route::post('/users/{user}/impersonate', [AdminUserController::class, 'impersonate'])->name('users.impersonate');

    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/create', [AdminNotificationController::class, 'create'])->name('notifications.create');
    Route::post('/notifications', [AdminNotificationController::class, 'store'])->name('notifications.store');

    Route::get('/payroll-rates', [\App\Http\Controllers\Admin\AdminPayrollRateController::class, 'index'])->name('payroll-rates.index');
    Route::post('/payroll-rates', [\App\Http\Controllers\Admin\AdminPayrollRateController::class, 'save'])->name('payroll-rates.save');
});

// Stop impersonation (outside admin middleware - the impersonated user is not admin)
Route::post('/admin/stop-impersonating', [AdminUserController::class, 'stopImpersonating'])
    ->middleware('auth')
    ->name('admin.stop-impersonating');

require __DIR__.'/auth.php';
