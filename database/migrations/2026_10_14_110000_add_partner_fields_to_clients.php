<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Партнери: купувачи, добавувачи (или двете) и физички лица (договори на дело)
        Schema::table('clients', function (Blueprint $table) {
            $table->string('partner_type', 20)->default('customer')->after('user_id'); // customer | supplier | both
            $table->string('kind', 20)->default('company')->after('partner_type');     // company | individual
            $table->string('embg', 13)->nullable()->after('registration_number');
            $table->boolean('is_foreign')->default(false)->after('country');
        });

        // Clients used on incoming invoices are suppliers (both, if they also bought from us)
        $suppliers = DB::table('incoming_invoices')->whereNotNull('client_id')->distinct()->pluck('client_id');
        $buyers = DB::table('invoices')->whereIn('client_id', $suppliers)->distinct()->pluck('client_id');
        DB::table('clients')->whereIn('id', $suppliers)->update(['partner_type' => 'supplier']);
        DB::table('clients')->whereIn('id', $buyers)->update(['partner_type' => 'both']);

        // Приемница: добавувач и влезна фактура
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('user_id')->constrained('clients')->nullOnDelete();
            $table->foreignId('incoming_invoice_id')->nullable()->after('supplier_id')->constrained('incoming_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('incoming_invoice_id');
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['partner_type', 'kind', 'embg', 'is_foreign']));
    }
};
