<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lemburan', function (Blueprint $table) {
            $table->id();
            $table->date('tgl_lembur');
            $table->time('waktu_mulai');
            $table->time('waktu_selesai');
            $table->integer('total_duration');
            $table->text('keterangan_pengerjaan');
            $table->string('ttd_karyawan')->nullable();
            $table->string('ttd_atasan')->nullable();
            $table->enum('status', ['approved', 'rejected', 'pending'])->default('pending');
            $table->text('alasan_penolakan')->nullable();
            $table->unsignedBigInteger('employee_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lemburan');
    }
};
