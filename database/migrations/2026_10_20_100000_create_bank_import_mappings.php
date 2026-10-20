<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Column choices for a bank's CSV export, remembered by the file's header row */
    public function up(): void
    {
        Schema::create('bank_import_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('signature', 64);
            $table->json('mapping');
            $table->timestamps();
            $table->unique(['user_id', 'signature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_import_mappings');
    }
};
