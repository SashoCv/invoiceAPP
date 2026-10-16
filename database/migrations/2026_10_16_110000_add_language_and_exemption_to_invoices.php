<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Фактура кон странство: јазик на документот и основ за ослободување од ДДВ
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('language', 5)->default('mk')->after('vat_regime');      // mk | en | mk_en
            $table->string('vat_exemption', 30)->nullable()->after('language');     // export_goods | foreign_services
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['language', 'vat_exemption']));
    }
};
