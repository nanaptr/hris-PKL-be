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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('nik', 16)->unique()->nullable();
            $table->string('name');
            $table->date('birth_date')->nullable();
            $table->string('education')->nullable();
            $table->text('address')->nullable();
            $table->text('place_of_birth')->nullable();
            $table->date('join_date');

            // Foreign key untuk divisions dan positions
            $table->foreignId('division_id')->constrained('divisions')->onDelete('cascade');
            $table->foreignId('position_id')->constrained('positions')->onDelete('cascade');

            // Relasi ke tabel users (nullable jika tidak selalu memiliki akun user)
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');

            $table->text('photo')->nullable(); // Ubah dari string ke text agar bisa menyimpan URL panjang
            $table->timestamps();
        });
    }   

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
