<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // е-Фактура (УЈП): статус и идентификатор по испраќање
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('efaktura_status', 20)->nullable()->after('status'); // null | sent | accepted | rejected
            $table->string('efaktura_id', 80)->nullable()->after('efaktura_status');
            $table->timestamp('efaktura_sent_at')->nullable()->after('efaktura_id');
        });

        // Пристап на сметководител до фирма (фирма = корисничка сметка)
        Schema::create('account_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();       // фирмата
            $table->foreignId('accountant_id')->constrained('users')->cascadeOnDelete();  // сметководителот
            $table->string('role', 20)->default('accountant'); // accountant | readonly
            $table->timestamps();
            $table->unique(['owner_id', 'accountant_id']);
        });

        // Ревизорска трага: кој, што, кога променил
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // фирмата
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);           // created | updated | deleted
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('label')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('account_access');
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['efaktura_status', 'efaktura_id', 'efaktura_sent_at']));
    }
};
