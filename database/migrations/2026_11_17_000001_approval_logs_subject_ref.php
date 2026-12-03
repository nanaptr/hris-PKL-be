<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pengajuan dari aplikasi disimpan di tabel records dengan id teks (mis. LN-685979)
return new class extends Migration {
    public function up(): void
    {
        Schema::table('approval_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('subject_id')->nullable()->change();
            $table->string('subject_ref')->nullable()->after('subject_id');
            $table->index('subject_ref');
        });
    }

    public function down(): void
    {
        Schema::table('approval_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_ref']);
            $table->dropColumn('subject_ref');
        });
    }
};
