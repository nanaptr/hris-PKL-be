<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Penanda email slip gaji sudah terkirim (kosong = belum / gagal, bisa dikirim ulang)
return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->timestamp('emailed_at')->nullable()->after('paid_by');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn('emailed_at');
        });
    }
};
