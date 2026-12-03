<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->bigInteger('base_salary')->default(0);
            $table->bigInteger('allowance')->default(0);
            $table->bigInteger('bonus')->default(0);
            $table->bigInteger('gross')->default(0);
            $table->decimal('absent_days', 5, 1)->default(0);
            $table->decimal('absent_days_override', 5, 1)->nullable();
            $table->bigInteger('absent_deduction')->default(0);
            $table->bigInteger('bpjs_kesehatan')->default(0);
            $table->bigInteger('bpjs_jht')->default(0);
            $table->bigInteger('bpjs_jp')->default(0);
            $table->string('ptkp_status', 8)->nullable();
            $table->decimal('ter_rate', 5, 2)->default(0);
            $table->bigInteger('pph21')->default(0);
            $table->bigInteger('loan_deduction')->default(0);
            $table->bigInteger('other_deduction')->default(0);
            $table->bigInteger('overtime')->default(0);
            $table->bigInteger('net')->default(0);
            $table->string('bank')->nullable();
            $table->string('account_number', 20)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamps();
            $table->timestamp('emailed_at')->nullable();

            $table->unique(['payroll_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
    }
};
