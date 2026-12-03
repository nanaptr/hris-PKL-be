migrations employees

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
        Schema::table('employees', function (Blueprint $table) {
            // Menambahkan field baru dengan pengecekan apakah kolom sudah ada
            if (!Schema::hasColumn('employees', 'employee_grade')) {
                $table->string('employee_grade')->nullable()->after('photo');
            }
            if (!Schema::hasColumn('employees', 'level')) {
                $table->string('level')->nullable()->after('employee_grade');
            }
            if (!Schema::hasColumn('employees', 'gender')) {
                $table->enum('gender', ['Laki-Laki', 'Perempuan', 'other'])->nullable()->after('level');
            }
            if (!Schema::hasColumn('employees', 'religion')) {
                $table->string('religion')->nullable()->after('gender');
            }
            if (!Schema::hasColumn('employees', 'emergency_contact')) {
                $table->string('emergency_contact')->nullable()->after('religion');
            }
            if (!Schema::hasColumn('employees', 'npwp')) {
                $table->string('npwp', 20)->nullable()->after('emergency_contact');
            }
            if (!Schema::hasColumn('employees', 'bpjs_tk')) {
                $table->string('bpjs_tk', 20)->nullable()->after('npwp');
            }
            if (!Schema::hasColumn('employees', 'bpjs_kesehatan')) {
                $table->string('bpjs_kesehatan', 20)->nullable()->after('bpjs_tk');
            }
            if (!Schema::hasColumn('employees', 'bank')) {
                $table->string('bank')->nullable()->after('bpjs_kesehatan');
            }
            if (!Schema::hasColumn('employees', 'account_number')) {
                $table->string('account_number', 20)->nullable()->after('bank');
            }
            if (!Schema::hasColumn('employees', 'phone_number')) {
                $table->string('phone_number', 15)->nullable()->after('account_number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Daftar kolom yang akan dihapus jika rollback
            $columns = [
                'employee_grade',
                'level',
                'gender',
                'religion',
                'emergency_contact',
                'npwp',
                'bpjs_tk',
                'bpjs_kesehatan',
                'bank',
                'account_number',
                'phone_number'
            ];

            // Hanya hapus kolom yang ada
            foreach ($columns as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
