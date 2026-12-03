<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateLoansTable extends Migration
{
    public function up()
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('employee_name'); 
            $table->date('join_date');      
            $table->string('position');     
            $table->date('submission_date')->nullable();
            $table->string('loan_type')->nullable();
            $table->decimal('amount', 12, 2)->default(0.00);
            $table->integer('tenor')->default(0);
            $table->date('disbursement_date')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->decimal('current_installment', 12, 2)->default(0.00);
            $table->decimal('approved_installment', 12, 2)->default(0.00);
            $table->decimal('other_deductions', 12, 2)->default(0.00);
            $table->decimal('remaining_balance', 12, 2)->default(0.00);
            $table->decimal('approved_amount', 12, 2)->default(0.00);
            $table->string('hr_approval')->nullable();
            $table->string('finance_approval')->nullable();
            $table->string('cco_approval')->nullable();
            $table->string('ceo_approval')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('loans');
    }
}
