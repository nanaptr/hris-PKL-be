<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Gaji karyawan (komponen tetap) dan payroll bulanan beserta rincian per karyawan
return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->bigInteger('base_salary')->default(0);      // gaji pokok per bulan
            $table->bigInteger('fixed_allowance')->default(0);  // tunjangan tetap per bulan
            $table->string('ptkp_status', 8)->default('TK/0');  // dasar tarif PPh 21
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7)->unique();                 // 'YYYY-MM'
            $table->string('status', 12)->default('draft');      // draft -> approved -> paid
            $table->date('pay_date')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->bigInteger('base_salary')->default(0);
            $table->bigInteger('allowance')->default(0);
            $table->bigInteger('bonus')->default(0);             // diisi HR (tambahan)
            $table->bigInteger('gross')->default(0);
            $table->decimal('absent_days', 5, 1)->default(0);    // hasil hitung dari absensi
            $table->decimal('absent_days_override', 5, 1)->nullable(); // koreksi HR bila hitungan otomatis kurang tepat
            $table->bigInteger('absent_deduction')->default(0);
            $table->bigInteger('bpjs_kesehatan')->default(0);
            $table->bigInteger('bpjs_jht')->default(0);
            $table->bigInteger('bpjs_jp')->default(0);
            $table->string('ptkp_status', 8)->nullable();
            $table->decimal('ter_rate', 5, 2)->default(0);
            $table->bigInteger('pph21')->default(0);
            $table->bigInteger('loan_deduction')->default(0);    // cicilan pinjaman yang terpotong pada periode ini
            $table->bigInteger('other_deduction')->default(0);   // potongan lain dari HR
            $table->bigInteger('overtime')->default(0);          // disiapkan untuk modul lembur (belum dipakai)
            $table->bigInteger('net')->default(0);
            $table->string('bank', 191)->nullable();
            $table->string('account_number', 20)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamps();
            $table->unique(['payroll_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('employee_salaries');
    }
};
