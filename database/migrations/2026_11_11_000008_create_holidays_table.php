<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Libur nasional dan cuti bersama
        Schema::create('holidays', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->string('name');
            $table->string('type', 20)->default('nasional');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
