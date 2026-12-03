<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            // ABS-01: selfie live capture (path di disk private)
            $table->string('check_in_photo')->nullable();
            // ABS-02/03: jarak ke kantor (meter) dan penanda di luar radius
            $table->unsignedInteger('check_in_distance')->nullable();
            $table->unsignedInteger('check_out_distance')->nullable();
            $table->boolean('check_in_outside_radius')->default(false);
            $table->boolean('check_out_outside_radius')->default(false);
            // ABS-12/13: penanda untuk hitung warning bulanan
            $table->boolean('is_late')->default(false);
            $table->boolean('is_early_leave')->default(false);
            $table->boolean('is_overtime')->default(false);
            $table->boolean('is_late_checkout')->default(false); // ABS-06 lupa clock out
            $table->string('ip_address', 45)->nullable();

            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex(['date']);
            $table->dropColumn([
                'check_in_photo', 'check_in_distance', 'check_out_distance',
                'check_in_outside_radius', 'check_out_outside_radius',
                'is_late', 'is_early_leave', 'is_overtime', 'is_late_checkout', 'ip_address',
            ]);
        });
    }
};
