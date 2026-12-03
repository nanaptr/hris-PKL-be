<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dipulihkan agar folder sama dengan tabel `migrations` di database yang sudah berjalan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuti', function (Blueprint $table) {
            if (!Schema::hasColumn('cuti', 'judul')) {
                $table->string('judul')->nullable();
            }
            if (!Schema::hasColumn('cuti', 'surat_dokter')) {
                $table->string('surat_dokter')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cuti', function (Blueprint $table) {
            foreach (['judul', 'surat_dokter'] as $col) {
                if (Schema::hasColumn('cuti', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
