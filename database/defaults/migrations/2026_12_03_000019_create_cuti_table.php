<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuti', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_karyawan')->constrained('employees')->cascadeOnDelete();
            $table->date('tanggal_mulai_cuti');
            $table->date('tanggal_selesai_cuti');
            $table->text('keterangan');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->integer('sisa_hari')->default(12);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamps();
            $table->string('judul')->nullable();
            $table->string('surat_dokter')->nullable();
            $table->string('type', 20)->default('tahunan');
            $table->smallInteger('days')->default(0);
            $table->smallInteger('days_deducted')->default(0);
            $table->string('attachment_path')->nullable();
            $table->string('approval_stage', 10)->default('head');
            $table->foreignId('head_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_approved_at')->nullable();
            $table->text('head_notes')->nullable();
            $table->string('record_id', 64)->nullable()->unique();

            $table->index(['status', 'approval_stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuti');
    }
};
