<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Документ кон ставка од извод (фискална сметка, фактура, договор) — за плаќањата со картичка
 * и другите трошоци без влезна фактура. Проверките на изводот бараат документ за секој трошок.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $t) {
            $t->string('document_path')->nullable()->after('match_suggestion');
            $t->string('document_name')->nullable()->after('document_path');
            $t->timestamp('document_uploaded_at')->nullable()->after('document_name');
        });
    }

    public function down(): void
    {
        Schema::table('bank_transactions', fn (Blueprint $t) => $t->dropColumn(['document_path', 'document_name', 'document_uploaded_at']));
    }
};
