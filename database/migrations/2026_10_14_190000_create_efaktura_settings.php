<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // е-Фактура (УЈП) по фирма: околина, EUJP-ID на потписникот, сертификат за потпишување (JWS RS256)
        Schema::create('efaktura_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('environment', 10)->default('test'); // test | production
            $table->string('eujp_id', 50)->nullable();          // X-EUJP-ID — идентификатор на потписникот во еУЈП
            $table->string('certificate_path')->nullable();     // .p12 / .pfx (шифриран на диск)
            $table->text('certificate_password')->nullable();   // encrypted cast
            $table->string('certificate_serial', 80)->nullable(); // X-SERIAL-NUMBER
            $table->string('certificate_subject')->nullable();
            $table->date('certificate_valid_to')->nullable();
            $table->boolean('auto_send')->default(false);       // испрати автоматски при издавање
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('efaktura_status_code', 4)->nullable()->after('efaktura_status'); // 01, 03, 04, 05, 07…
            $table->string('efaktura_qr_link')->nullable()->after('efaktura_id');
            $table->text('efaktura_error')->nullable()->after('efaktura_qr_link');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['efaktura_status_code', 'efaktura_qr_link', 'efaktura_error']));
        Schema::dropIfExists('efaktura_settings');
    }
};
