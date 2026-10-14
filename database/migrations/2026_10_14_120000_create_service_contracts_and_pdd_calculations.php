<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Видови приход за е-ПДД (податок, не код): стапка, нормирани трошоци, придонеси, важење
        Schema::create('income_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);            // S1.16
            $table->string('group_code', 10);      // 20 — Доход од работа
            $table->string('group_name');
            $table->string('name');
            $table->decimal('tax_rate', 5, 2);     // ПДД %
            $table->decimal('normalized_costs', 5, 2)->default(0); // нормирани трошоци %
            $table->json('contributions')->nullable(); // {"pio":18.8,...} кога се плаќаат
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
            $table->unique(['code', 'valid_from']);
        });

        DB::table('income_types')->insert([
            'code' => 'S1.16', 'group_code' => '20', 'group_name' => 'Доход од работа',
            'name' => 'Примања по основ на други извршени повремени или привремени услуги',
            'tax_rate' => 10, 'normalized_costs' => 0, 'contributions' => null,
            'valid_from' => '2019-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // е-ПДД пресметка → Рекапитулација од УЈП (број, статус, фолио) → еден збирен налог
        Schema::create('pdd_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);              // ПДД-1/2026
            $table->date('payment_date');
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('tax', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->string('status', 20)->default('draft'); // draft | submitted | accepted | paid
            $table->string('ujp_number', 30)->nullable();
            $table->date('ujp_date')->nullable();
            $table->string('ujp_status', 50)->nullable();
            $table->string('folio_number', 30)->nullable();
            $table->decimal('ujp_gross', 14, 2)->nullable();
            $table->decimal('ujp_tax', 14, 2)->nullable();
            $table->decimal('ujp_net', 14, 2)->nullable();
            $table->string('recap_path')->nullable();
            $table->date('paid_at')->nullable();
            $table->foreignId('bank_transaction_id')->nullable()->constrained('bank_transactions')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Договор на дело со физичко лице
        Schema::create('service_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients'); // физичко лице
            $table->foreignId('pdd_calculation_id')->nullable()->constrained('pdd_calculations')->nullOnDelete();
            $table->string('number', 30);                // ДД-1/2026
            $table->date('date');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->text('description');
            $table->string('income_type_code', 20)->default('S1.16');
            $table->string('amount_basis', 10)->default('net'); // net | gross — what was agreed
            $table->decimal('gross', 14, 2);
            $table->decimal('normalized_costs', 14, 2)->default(0);
            $table->decimal('tax_base', 14, 2);
            $table->decimal('tax', 14, 2);
            $table->decimal('net', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_contracts');
        Schema::dropIfExists('pdd_calculations');
        Schema::dropIfExists('income_types');
    }
};
