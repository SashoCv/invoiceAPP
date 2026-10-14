<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short names for polymorphic links (плаќања, книжења)
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
            'invoice' => \App\Models\Invoice::class,
            'incoming_invoice' => \App\Models\IncomingInvoice::class,
            'pdd_calculation' => \App\Models\PddCalculation::class,
            'bank_transaction' => \App\Models\BankTransaction::class,
            'cash_entry' => \App\Models\CashEntry::class,
        ]);
    }
}
