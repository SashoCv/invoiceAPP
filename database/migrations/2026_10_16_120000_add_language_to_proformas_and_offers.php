<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Јазик на документот (mk | en | mk_en) — профактури и понуди кон странски купувачи
        foreach (['proforma_invoices', 'offers'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->string('language', 5)->default('mk')->after('currency'));
        }
    }

    public function down(): void
    {
        foreach (['proforma_invoices', 'offers'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('language'));
        }
    }
};
