<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dipulihkan agar folder sama dengan tabel `migrations` di database yang sudah berjalan.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('attendances', 'photo_url')) {
            Schema::table('attendances', fn (Blueprint $table) => $table->string('photo_url')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendances', 'photo_url')) {
            Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('photo_url'));
        }
    }
};
