<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сметковен план на фирмата (од Правилникот, Сл. весник 174/2011) + аналитички подсметки
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code', 12);
            $table->string('name');
            $table->unsignedTinyInteger('class');
            $table->string('group_code', 2);
            $table->boolean('is_custom')->default(false); // аналитичка подсметка на фирмата
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'code']);
        });

        // Дневник: налози за книжење
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number')->nullable();
            $table->date('date');
            $table->string('kind', 20)->default('auto'); // auto | manual | opening | closing
            $table->string('doc_type', 30)->nullable();  // invoice, receipt, shopify_day, bank, pdd…
            $table->string('source_key', 80)->nullable(); // which document made it (auto entries)
            $table->string('description');
            $table->timestamps();
            $table->index(['user_id', 'date']);
            $table->index(['user_id', 'source_key']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('account_code', 12);
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->foreignId('partner_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('description')->nullable();
            $table->index(['user_id', 'account_code', 'date']);
            $table->index(['user_id', 'partner_id']);
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->date('books_from')->nullable()->after('vat_checklist');    // од кога се води книговодството во програмата
            $table->date('locked_until')->nullable()->after('books_from');     // заклучен период
            $table->json('account_mapping')->nullable()->after('locked_until'); // промени на стандардните сметки
            $table->timestamp('posted_at')->nullable()->after('account_mapping');
        });
    }

    public function down(): void
    {
        Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn(['books_from', 'locked_until', 'account_mapping', 'posted_at']));
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
