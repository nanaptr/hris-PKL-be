<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id('id_asset'); 
            $table->enum('berita_acara', ['Pengembalian', 'Serah Terima']); 
            $table->string('nama_barang');
            $table->string('jenis_barang'); 
            $table->text('spesifikasi'); 
            $table->integer('jumlah_barang'); 
            $table->date('tanggal_terima'); 
            $table->foreignId('id_karyawan')->constrained('employees')->onDelete('cascade');
            $table->foreignId('id_karyawan_penerima')->nullable()->constrained('employees')->onDelete('cascade'); 
            $table->string('gambar_barang', 255)->nullable(); 
            $table->timestamps(); 
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assets'); 
    }
};