<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Фиксна копија на издадена фактура: податоците за издавачот и купувачот и курсот се запишуваат
 * при издавање, па подоцнежна промена на фирмата / партнерот не ја менува веќе издадената фактура.
 * Постоечките издадени фактури добиваат снимка од сегашните податоци (најдоброто што постои).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('snapshot')->nullable()->after('issued_at');
        });

        \App\Models\Invoice::withTrashed()->where('status', '!=', 'draft')->whereNull('snapshot')
            ->with(['client', 'user.agency'])->chunkById(200, function ($invoices) {
                foreach ($invoices as $invoice) {
                    $snap = $invoice->buildSnapshot();
                    // Фактура со пресметан ДДВ е издадена како обврзник, без оглед на денешниот статус
                    $snap['vat_payer'] = $snap['vat_payer'] || (float) $invoice->tax_amount > 0;
                    $invoice->forceFill(['snapshot' => $snap])->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('snapshot'));
    }
};
