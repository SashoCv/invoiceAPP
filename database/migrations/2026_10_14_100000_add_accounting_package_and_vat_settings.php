<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Пакет: basic (фактури, магацин, ЕТ, Shopify) | accounting (+ сметководство)
        Schema::table('users', function (Blueprint $table) {
            $table->string('plan', 20)->default('basic')->after('role');
        });

        // ДДВ и даночни поставки на фирмата (ДДВ-01 / ДДВ-04)
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('vat_status', 20)->default('payer')->after('display_currency'); // payer | non_payer
            $table->string('vat_period', 20)->default('quarterly')->after('vat_status');   // monthly | quarterly
            $table->date('vat_registered_from')->nullable()->after('vat_period');
            $table->string('legal_form', 50)->nullable()->after('vat_registered_from');
            $table->string('activity_code', 20)->nullable()->after('legal_form');
            $table->string('activity_description')->nullable()->after('activity_code');
            $table->string('signatory_name')->nullable();
            $table->string('signatory_embg', 13)->nullable();
            $table->string('signatory_role')->nullable();
            $table->string('signatory_address')->nullable();
            $table->string('signatory_email')->nullable();
            $table->string('signatory_phone')->nullable();
            $table->string('accountant_name')->nullable();
            $table->string('accountant_tax_number', 20)->nullable();
            $table->string('accountant_address')->nullable();
            $table->string('accountant_email')->nullable();
            $table->string('accountant_phone')->nullable();
            $table->json('vat_checklist')->nullable(); // водич за регистрација: поднесена ДДВ-01 итн.
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('plan'));
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn([
            'vat_status', 'vat_period', 'vat_registered_from', 'legal_form', 'activity_code', 'activity_description',
            'signatory_name', 'signatory_embg', 'signatory_role', 'signatory_address', 'signatory_email', 'signatory_phone',
            'accountant_name', 'accountant_tax_number', 'accountant_address', 'accountant_email', 'accountant_phone', 'vat_checklist',
        ]));
    }
};
