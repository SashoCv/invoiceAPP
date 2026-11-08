<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Промени од UX ревизијата (08.11.2026):
 *  - децимални количини (кг, л, м, час) на фактури, профактури, понуди и залиха — 3 децимали;
 *  - датум на промет на фактурата (ЗДДВ чл. 53 ст. 10 т. 4) и време на издавање;
 *  - број на документот од добавувачот на приемницата;
 *  - нацрт повеќе не се книжи: досегашните „нацрти“ се реално издадени фактури
 *    (секоја зачувана фактура досега стануваше нацрт), па се означуваат како издадени.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->decimal('quantity', 12, 3)->default(1)->change());
        Schema::table('proforma_invoice_items', fn (Blueprint $t) => $t->decimal('quantity', 12, 3)->change());
        Schema::table('offer_items', fn (Blueprint $t) => $t->decimal('quantity', 12, 3)->change());
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->decimal('quantity', 12, 3)->change();
            $t->decimal('quantity_before', 12, 3)->change();
            $t->decimal('quantity_after', 12, 3)->change();
        });
        Schema::table('articles', fn (Blueprint $t) => $t->decimal('stock_quantity', 12, 3)->default(0)->change());

        Schema::table('invoices', function (Blueprint $t) {
            $t->date('supply_date')->nullable()->after('issue_date');
            $t->timestamp('issued_at')->nullable()->after('status');
        });

        Schema::table('goods_receipts', function (Blueprint $t) {
            $t->string('supplier_document', 100)->nullable()->after('supplier_id');
        });

        // Досегашните нацрти се веќе книжени, во ДДВ и во залихата — ги задржуваме така.
        DB::table('invoices')->where('status', 'draft')->update([
            'status' => 'sent',
            'issued_at' => DB::raw('created_at'),
        ]);
        DB::table('invoices')->whereNull('issued_at')->update(['issued_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('goods_receipts', fn (Blueprint $t) => $t->dropColumn('supplier_document'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['supply_date', 'issued_at']));
        // Количините остануваат децимални: враќање на int би ги заокружило внесените 1,5 кг.
    }
};
