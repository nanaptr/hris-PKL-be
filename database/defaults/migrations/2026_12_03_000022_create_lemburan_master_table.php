<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lemburan_master', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id'); // tanpa FK, sesuai skema saat ini
            $table->json('lemburan_id');
            $table->integer('total_lemburan');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lemburan_master');
    }
};
