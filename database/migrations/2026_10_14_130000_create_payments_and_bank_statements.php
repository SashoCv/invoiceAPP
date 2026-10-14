<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Извод како целина: број, датум, почетно / крајно салдо, извор (рачно, фајл, API)
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('number', 30)->nullable();
            $table->date('date');
            $table->string('currency', 3)->default('MKD');
            $table->decimal('opening_balance', 14, 2)->nullable();
            $table->decimal('closing_balance', 14, 2)->nullable();
            $table->decimal('total_in', 14, 2)->default(0);
            $table->decimal('total_out', 14, 2)->default(0);
            $table->string('source', 20)->default('manual'); // manual | file | api
            $table->string('file_name')->nullable();
            $table->string('batch_id')->nullable()->index(); // the manual batch it came from
            $table->timestamps();
        });

        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->foreignId('bank_statement_id')->nullable()->after('bank_account_id')->constrained('bank_statements')->cascadeOnDelete();
            $table->string('counterparty_name')->nullable()->after('reference');
            $table->string('counterparty_account', 50)->nullable()->after('counterparty_name');
            $table->string('counterparty_tax_number', 20)->nullable()->after('counterparty_account');
            $table->string('payment_reference', 50)->nullable()->after('counterparty_tax_number'); // повикување на број
            $table->string('external_id', 100)->nullable()->after('payment_reference');            // за да не се увезе двапати
            $table->string('match_status', 20)->default('unmatched')->after('external_id');       // matched | suggested | unmatched | ignored
            $table->json('match_suggestion')->nullable()->after('match_status');
            $table->string('category', 30)->nullable()->after('match_suggestion');                // card_settlement, bank_fee, tax, salary…
        });

        // Распределба на плаќање на документи: делумно, аванс, една уплата за повеќе фактури, компензација
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('source');   // bank_transaction | cash_entry | null (рачно / компензација)
            $table->morphs('document');         // invoice | incoming_invoice | pdd_calculation
            $table->decimal('amount', 14, 2);   // во валутата на документот
            $table->date('date');
            $table->string('kind', 20)->default('payment'); // payment | manual | compensation | advance
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('paid_amount', 14, 2)->default(0)->after('total');
        });
        Schema::table('incoming_invoices', function (Blueprint $table) {
            $table->decimal('paid_amount', 14, 2)->default(0)->after('amount');
        });

        $now = now();

        // Секој досегашен рачен „извод“ (batch) станува извод
        $batches = DB::table('bank_transactions')->whereNotNull('batch_id')
            ->selectRaw('user_id, batch_id, MIN(bank_account_id) as bank_account_id, MIN(batch_number) as batch_number, MIN(batch_year) as batch_year, MIN(date) as date, MIN(currency) as currency,
                SUM(CASE WHEN type = "income" THEN amount ELSE 0 END) as total_in, SUM(CASE WHEN type = "expense" THEN amount ELSE 0 END) as total_out')
            ->groupBy('user_id', 'batch_id')->get();
        foreach ($batches as $b) {
            $id = DB::table('bank_statements')->insertGetId([
                'user_id' => $b->user_id, 'bank_account_id' => $b->bank_account_id,
                'number' => $b->batch_number ? $b->batch_number . '/' . $b->batch_year : null,
                'date' => $b->date, 'currency' => $b->currency ?: 'MKD', 'total_in' => $b->total_in, 'total_out' => $b->total_out,
                'source' => 'manual', 'batch_id' => $b->batch_id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('bank_transactions')->where('batch_id', $b->batch_id)->update(['bank_statement_id' => $id]);
        }

        // Досегашни поврзувања уплата → фактура стануваат распределби
        foreach (DB::table('bank_transactions as bt')->join('invoices as i', 'i.id', '=', 'bt.invoice_id')
            ->where('bt.type', 'income')->get(['bt.id', 'bt.user_id', 'bt.amount', 'bt.date', 'i.id as invoice_id', 'i.total']) as $t) {
            DB::table('payment_allocations')->insert([
                'user_id' => $t->user_id, 'source_type' => 'bank_transaction', 'source_id' => $t->id,
                'document_type' => 'invoice', 'document_id' => $t->invoice_id, 'amount' => min((float) $t->amount, (float) $t->total),
                'date' => $t->date, 'kind' => 'payment', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('bank_transactions')->where('id', $t->id)->update(['match_status' => 'matched']);
        }
        DB::table('bank_transactions')->whereNull('invoice_id')->whereIn('id', DB::table('expenses')->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->update(['match_status' => 'matched', 'category' => 'expense']);

        // Фактури означени „платено“ без уплата: рачна распределба за остатокот
        foreach (DB::table('invoices')->where('status', 'paid')->whereNull('deleted_at')->get(['id', 'user_id', 'total', 'paid_date', 'issue_date']) as $inv) {
            $paid = (float) DB::table('payment_allocations')->where('document_type', 'invoice')->where('document_id', $inv->id)->sum('amount');
            if ($inv->total - $paid > 0.5) {
                DB::table('payment_allocations')->insert([
                    'user_id' => $inv->user_id, 'document_type' => 'invoice', 'document_id' => $inv->id, 'amount' => $inv->total - $paid,
                    'date' => $inv->paid_date ?? $inv->issue_date, 'kind' => 'manual', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        foreach (DB::table('incoming_invoices')->where('status', 'paid')->get(['id', 'user_id', 'amount', 'paid_date', 'date']) as $inv) {
            DB::table('payment_allocations')->insert([
                'user_id' => $inv->user_id, 'document_type' => 'incoming_invoice', 'document_id' => $inv->id, 'amount' => $inv->amount,
                'date' => $inv->paid_date ?? $inv->date, 'kind' => 'manual', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        DB::statement("UPDATE invoices i SET paid_amount = (SELECT COALESCE(SUM(amount), 0) FROM payment_allocations a WHERE a.document_type = 'invoice' AND a.document_id = i.id)");
        DB::statement("UPDATE incoming_invoices i SET paid_amount = (SELECT COALESCE(SUM(amount), 0) FROM payment_allocations a WHERE a.document_type = 'incoming_invoice' AND a.document_id = i.id)");
    }

    public function down(): void
    {
        Schema::table('incoming_invoices', fn (Blueprint $table) => $table->dropColumn('paid_amount'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('paid_amount'));
        Schema::dropIfExists('payment_allocations');
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_statement_id');
            $table->dropColumn(['counterparty_name', 'counterparty_account', 'counterparty_tax_number', 'payment_reference', 'external_id', 'match_status', 'match_suggestion', 'category']);
        });
        Schema::dropIfExists('bank_statements');
    }
};
