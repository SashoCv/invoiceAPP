<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Стапки за плата по година (податок, не код): придонеси, ПДД, лично ослободување, основици
        Schema::create('payroll_rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->decimal('pio', 5, 2);           // пензиско и инвалидско
            $table->decimal('health', 5, 2);        // здравствено
            $table->decimal('employment', 5, 2);    // вработување
            $table->decimal('additional', 5, 2);    // дополнително (повреда при работа / професионално заболување)
            $table->decimal('pit', 5, 2);           // персонален данок
            $table->decimal('personal_allowance', 12, 2); // лично ослободување месечно
            $table->decimal('min_base', 12, 2)->nullable(); // најниска основица за придонеси
            $table->decimal('max_base', 12, 2)->nullable(); // највисока основица за придонеси
            $table->decimal('min_net_wage', 12, 2)->nullable();
            $table->timestamps();
        });
        DB::table('payroll_rates')->insert([
            'year' => 2026, 'pio' => 18.8, 'health' => 7.5, 'employment' => 1.2, 'additional' => 0.5, 'pit' => 10,
            'personal_allowance' => 10932, 'min_base' => null, 'max_base' => null, 'min_net_wage' => 26045,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('embg', 13);
            $table->string('position')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('hours_per_week', 4, 1)->default(40);
            $table->string('salary_basis', 10)->default('net'); // net | gross — договорена плата
            $table->decimal('salary', 12, 2);
            $table->string('bank_account', 50)->nullable();
            $table->string('bank_name')->nullable();
            $table->boolean('personal_allowance')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);              // 2026-10
            $table->date('payment_date');
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('contributions', 14, 2)->default(0);
            $table->decimal('pit', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->string('status', 20)->default('draft'); // draft | submitted | paid
            $table->timestamps();
            $table->unique(['user_id', 'period']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('hours', 6, 1)->nullable();
            $table->decimal('gross', 12, 2);
            $table->decimal('pio', 12, 2);
            $table->decimal('health', 12, 2);
            $table->decimal('employment', 12, 2);
            $table->decimal('additional', 12, 2);
            $table->decimal('allowance', 12, 2);
            $table->decimal('tax_base', 12, 2);
            $table->decimal('pit', 12, 2);
            $table->decimal('net', 12, 2);
        });

        // Регистар на основни средства (Уредба за номенклатурата, Сл. весник 277/2019)
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('incoming_invoice_id')->nullable()->constrained('incoming_invoices')->nullOnDelete();
            $table->string('inventory_number', 30)->nullable();
            $table->string('name');
            $table->string('group_code', 5);           // 2.4 …
            $table->decimal('rate', 5, 2);              // годишна стапка (до +50% од пропишаната)
            $table->date('acquired_at');
            $table->decimal('cost', 14, 2);             // набавна вредност
            $table->decimal('opening_depreciation', 14, 2)->default(0); // акумулирана амортизација при внес (од претходен софтвер)
            $table->date('disposed_at')->nullable();
            $table->string('location')->nullable();
            $table->timestamps();
        });

        // Попис: пописна листа на залиха со утврдена количина
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('commission')->nullable(); // пописна комисија
            $table->string('status', 20)->default('draft'); // draft | posted
            $table->json('items');                    // [{article_id, book_qty, counted_qty, unit_cost}]
            $table->timestamps();
        });

        // Даночен биланс по година: непризнаени расходи и платени аконтации
        Schema::create('tax_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->json('adjustments')->nullable();   // непризнаени расходи по вид
            $table->decimal('advances_paid', 14, 2)->default(0);
            $table->string('regime', 10)->default('db'); // db | db_vp
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->unique(['user_id', 'year']);
        });
    }

    public function down(): void
    {
        foreach (['tax_balances', 'stock_counts', 'fixed_assets', 'payroll_items', 'payroll_runs', 'employees', 'payroll_rates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
