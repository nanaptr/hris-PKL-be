<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('date')->index();
            $table->date('end_date')->nullable();
            $table->time('check_in_time')->nullable();
            $table->time('check_out_time')->nullable();
            $table->json('check_in_location')->nullable();
            $table->json('check_out_location')->nullable();
            $table->text('check_in_notes')->nullable();
            $table->text('check_out_notes')->nullable();
            $table->string('status')->default('present');
            $table->string('work_type')->nullable();
            $table->timestamps();
            $table->string('work_duration')->nullable();
            $table->string('photo_url')->nullable();
            $table->string('check_in_photo')->nullable();
            $table->integer('check_in_distance')->nullable();
            $table->integer('check_out_distance')->nullable();
            $table->boolean('check_in_outside_radius')->default(false);
            $table->boolean('check_out_outside_radius')->default(false);
            $table->boolean('is_late')->default(false);
            $table->boolean('is_early_leave')->default(false);
            $table->boolean('is_overtime')->default(false);
            $table->boolean('is_late_checkout')->default(false);
            $table->string('ip_address', 45)->nullable();

            $table->index(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
