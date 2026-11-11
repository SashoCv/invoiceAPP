<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Трошоците по конто од контниот план наместо сите на 449: секоја категорија на трошок добива
 * конто (закупнина 414, телефон и интернет 411, реклама 417…), а влезната фактура — категорија.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->string('account_code', 10)->nullable()->after('color');
        });
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_category_id')->nullable()->after('cost_center_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('incoming_invoices', fn (Blueprint $table) => $table->dropColumn('expense_category_id'));
        Schema::table('expense_categories', fn (Blueprint $table) => $table->dropColumn('account_code'));
    }
};
