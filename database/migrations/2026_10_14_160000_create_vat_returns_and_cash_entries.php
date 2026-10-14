<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ДДВ-04 по даночен период: пресметани полиња, рачни полиња (увоз, поле 30) и статус
        Schema::create('vat_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->json('fields')->nullable();       // 1–32 при поднесување
            $table->json('manual')->nullable();       // рачно: 27, 28, 30, 32 и образложение за 30
            $table->string('status', 20)->default('draft'); // draft | submitted
            $table->date('submitted_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'period_from', 'period_to']);
        });

        // Благајна: уплатници и исплатници
        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);              // У-1/2026, И-1/2026
            $table->string('type', 10);                // in | out
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('person')->nullable();      // уплатил / примил
            $table->string('description');
            $table->string('category', 30)->nullable(); // sales, bank_deposit, bank_withdrawal, expense, advance, salary, other
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->decimal('cash_max', 14, 2)->nullable()->after('posted_at'); // благајнички максимум
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('cash_max'));
        Schema::dropIfExists('cash_entries');
        Schema::dropIfExists('vat_returns');
    }
};
