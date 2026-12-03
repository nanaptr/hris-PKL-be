<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penyimpanan dokumen per koleksi (cuti, pinjaman, meta karyawan) yang dipakai frontend.
        Schema::create('records', function (Blueprint $table) {
            $table->string('collection', 40);
            $table->string('id', 64);
            $table->string('owner_email')->nullable()->index();
            $table->json('data');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->primary(['collection', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('records');
    }
};
