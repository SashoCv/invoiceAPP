<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Вид на влезна фактура: трошок (4xx), стока (660 — преку приемница) или основно средство (01x)
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->string('kind', 20)->default('expense')->after('client_id'); // expense | goods | asset
        });

        // Bank items linked to an auto-created expense were tagged „expense“ only because every
        // outgoing item made one; let the matcher categorize them again (transfers, FX, fees…)
        DB::table('bank_transactions')->where('category', 'expense')
            ->whereNotIn('id', DB::table('payment_allocations')->where('source_type', 'bank_transaction')->select('source_id'))
            ->update(['category' => null, 'match_status' => 'unmatched']);
    }

    public function down(): void
    {
        Schema::table('incoming_invoices', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
