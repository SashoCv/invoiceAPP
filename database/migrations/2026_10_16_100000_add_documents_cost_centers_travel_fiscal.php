<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Места на трошок (профитни центри): продавница, е-трговија, проект…
        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'code']);
        });

        // Фактури: вид на документ (авансна, книжно одобрение / задолжение, сторно), врска со
        // основната фактура, пренесување на даночна обврска (чл. 32-а) и место на трошок
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('document_type', 20)->default('invoice')->after('invoice_year'); // invoice | advance | credit_note | debit_note | storno
            $table->foreignId('related_invoice_id')->nullable()->after('document_type')->constrained('invoices')->nullOnDelete();
            $table->string('reason_code', 10)->nullable()->after('related_invoice_id');     // S-1… (сторно), C01… (корекција)
            $table->string('reason')->nullable()->after('reason_code');
            $table->string('vat_regime', 30)->default('standard')->after('reason');          // standard | reverse_construction | reverse_waste
            $table->foreignId('cost_center_id')->nullable()->after('branch_id')->constrained('cost_centers')->nullOnDelete();
            $table->index(['user_id', 'document_type']);
        });

        // Авансни фактури одбиени во конечната фактура (износ со ДДВ, основа и ДДВ во валутата на фактурата)
        Schema::create('invoice_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('advance_invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('base', 14, 2);
            $table->decimal('tax', 14, 2);
            $table->timestamps();
            $table->unique(['invoice_id', 'advance_invoice_id']);
        });

        // Влезни фактури: книжно одобрение / задолжение од добавувач, пренесена обврска во земјата
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->string('document_type', 20)->default('invoice')->after('kind');      // invoice | credit_note | debit_note
            $table->foreignId('related_incoming_invoice_id')->nullable()->after('document_type')->constrained('incoming_invoices')->nullOnDelete();
            $table->string('vat_regime', 30)->default('standard')->after('related_incoming_invoice_id'); // standard | reverse_charge
            $table->decimal('reverse_charge_rate', 5, 2)->default(18)->after('vat_regime');
            $table->foreignId('cost_center_id')->nullable()->after('client_id')->constrained('cost_centers')->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('cost_center_id')->nullable()->after('category_id')->constrained('cost_centers')->nullOnDelete();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('cost_center_id')->nullable()->after('position')->constrained('cost_centers')->nullOnDelete();
        });
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->foreignId('cost_center_id')->nullable()->after('location')->constrained('cost_centers')->nullOnDelete();
        });
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->foreignId('cost_center_id')->nullable()->after('partner_id')->constrained('cost_centers')->nullOnDelete();
        });

        // Z-извештај од фискален апарат: промет по даночни стапки и по начин на плаќање
        Schema::table('daily_fiscal_reports', function (Blueprint $table) {
            $table->string('mode', 10)->default('register')->after('date');   // register (касата, се додава) | day (цел ден, заменува)
            $table->string('fiscal_device', 50)->nullable()->after('report_number');
            $table->decimal('gross_18', 15, 2)->default(0)->after('amount');
            $table->decimal('gross_10', 15, 2)->default(0)->after('gross_18');
            $table->decimal('gross_5', 15, 2)->default(0)->after('gross_10');
            $table->decimal('gross_0', 15, 2)->default(0)->after('gross_5');
            $table->decimal('cash', 15, 2)->default(0)->after('gross_0');
            $table->decimal('card', 15, 2)->default(0)->after('cash');
            $table->decimal('other', 15, 2)->default(0)->after('card');
            $table->unsignedInteger('receipts')->nullable()->after('other');
            $table->foreignId('cost_center_id')->nullable()->after('receipts')->constrained('cost_centers')->nullOnDelete();
        });
        // Постоечките извештаи се внесени по стариот начин (го заменуваат прометот на денот во ЕТ):
        // со „register“ би се додале на фактурите и Shopify — двоен промет, ДДВ-04 и книжење
        \Illuminate\Support\Facades\DB::table('daily_fiscal_reports')->update(['mode' => 'day']);

        // Патни налози: службено патување во земјата и странство, дневници, км, сметки, аконтација
        Schema::create('travel_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->date('date');
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('person')->nullable();
            $table->string('position')->nullable();
            $table->string('destination');
            $table->string('country', 2)->default('MK');
            $table->string('purpose');
            $table->string('transport', 20)->default('own_car');     // own_car | company_car | bus | train | plane | other
            $table->string('vehicle')->nullable();
            $table->dateTime('departure_at');
            $table->dateTime('return_at')->nullable();
            $table->decimal('per_diem_rate', 12, 2)->default(0);      // износ на една дневница
            $table->string('per_diem_currency', 3)->default('MKD');
            $table->decimal('per_diem_count', 6, 1)->nullable();      // рачно (празно = пресметај од времето)
            $table->decimal('per_diem_reduction', 5, 2)->default(0);  // % намалување (обезбедена храна / сместување)
            $table->decimal('km', 10, 1)->default(0);
            $table->decimal('km_rate', 10, 2)->default(0);            // ден. по км (30% од цената на литар гориво)
            $table->decimal('accommodation', 12, 2)->default(0);
            $table->decimal('transport_cost', 12, 2)->default(0);
            $table->decimal('other_costs', 12, 2)->default(0);
            $table->decimal('advance', 12, 2)->default(0);            // аконтација (од благајна)
            $table->string('status', 20)->default('draft');           // draft | settled
            $table->date('settled_at')->nullable();
            $table->text('report')->nullable();                       // извештај од патувањето
            $table->foreignId('cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cash_entries', function (Blueprint $table) {
            $table->foreignId('daily_fiscal_report_id')->nullable()->after('category')->constrained('daily_fiscal_reports')->cascadeOnDelete();
            $table->foreignId('travel_order_id')->nullable()->after('daily_fiscal_report_id')->constrained('travel_orders')->nullOnDelete();
        });

        // Фирма: провизија на картички, патни трошоци по налог
        Schema::table('agencies', function (Blueprint $table) {
            $table->decimal('card_commission_rate', 5, 2)->nullable()->after('cash_max');
            $table->decimal('travel_per_diem', 12, 2)->nullable()->after('card_commission_rate');
            $table->decimal('travel_km_rate', 10, 2)->nullable()->after('travel_per_diem');
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn(['card_commission_rate', 'travel_per_diem', 'travel_km_rate']));
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('travel_order_id');
            $table->dropConstrainedForeignId('daily_fiscal_report_id');
        });
        Schema::dropIfExists('travel_orders');
        Schema::table('daily_fiscal_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropColumn(['mode', 'fiscal_device', 'gross_18', 'gross_10', 'gross_5', 'gross_0', 'cash', 'card', 'other', 'receipts']);
        });
        foreach (['journal_lines', 'fixed_assets', 'employees', 'expenses'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropConstrainedForeignId('cost_center_id'));
        }
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropConstrainedForeignId('related_incoming_invoice_id');
            $table->dropColumn(['document_type', 'vat_regime', 'reverse_charge_rate']);
        });
        Schema::dropIfExists('invoice_advances');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'document_type']);
            $table->dropConstrainedForeignId('cost_center_id');
            $table->dropConstrainedForeignId('related_invoice_id');
            $table->dropColumn(['document_type', 'reason_code', 'reason', 'vat_regime']);
        });
        Schema::dropIfExists('cost_centers');
    }
};
