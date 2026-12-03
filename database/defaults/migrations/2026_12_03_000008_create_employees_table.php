<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('nik', 16)->nullable()->unique();
            $table->string('name');
            $table->date('birth_date')->nullable();
            $table->string('education')->nullable();
            $table->text('address')->nullable();
            $table->text('place_of_birth')->nullable();
            $table->date('join_date');
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
            $table->foreignId('position_id')->constrained('positions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('photo')->nullable();
            $table->timestamps();
            $table->text('photo_url')->nullable();
            $table->integer('sisa_cuti')->default(12);
            $table->string('employee_grade')->nullable();
            $table->string('level')->nullable();
            $table->enum('gender', ['Laki-Laki', 'Perempuan', 'other'])->nullable();
            $table->string('religion')->nullable();
            $table->string('emergency_contact')->nullable();
            $table->string('npwp', 20)->nullable();
            $table->string('bpjs_tk', 20)->nullable();
            $table->string('bpjs_kesehatan', 20)->nullable();
            $table->string('bank')->nullable();
            $table->string('account_number', 20)->nullable();
            $table->string('phone_number', 15)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
