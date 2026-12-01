<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Нов профил почнува со шаблонот „Formal“ (македонски формат) за фактури и профактури.
 * Се менува само default-от; постојните корисници го задржуваат шаблонот што го имаат.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invoice_template')->default('formal')->change();
            $table->string('proforma_template')->default('formal')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invoice_template')->default('classic')->change();
            $table->string('proforma_template')->default('classic')->change();
        });
    }
};
