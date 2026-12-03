<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateContractsTable extends Migration
{
    public function up()
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->onDelete('cascade');
            $table->enum('contract_type', ['PKWT', 'PKWTT'])->default('PKWT'); // Tambah contract_type
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status');
            $table->text('description')->default('Lorem ipsum dolor sit amet, consectetur adipiscing elit.'); // Tambah description
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('contracts');
    }
}