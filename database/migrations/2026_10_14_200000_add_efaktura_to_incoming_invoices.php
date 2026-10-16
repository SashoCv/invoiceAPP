<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Влезни е-Фактури преземени од УЈП: EUID и статус (прифатена / одбиена)
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->string('efaktura_euid', 80)->nullable()->after('notes');
            $table->string('efaktura_status_code', 4)->nullable()->after('efaktura_euid');
            $table->index(['user_id', 'efaktura_euid']);
        });
    }

    public function down(): void
    {
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'efaktura_euid']);
            $table->dropColumn(['efaktura_euid', 'efaktura_status_code']);
        });
    }
};
