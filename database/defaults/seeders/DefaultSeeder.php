<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder data default (master) untuk instalasi baru.
 * Berisi data referensi saja, bukan data transaksi (absensi, cuti, pinjaman, payroll, dll).
 *
 * Aman dijalankan ulang: setiap seeder hanya MENAMBAH baris yang belum ada dan
 * tidak menimpa perubahan yang sudah dibuat Admin/HR.
 *
 *   php artisan db:seed --class="Database\Defaults\Seeders\DefaultSeeder"
 */
class DefaultSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DivisionSeeder::class,
            PositionSeeder::class,
            AppSettingSeeder::class,
            HolidaySeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
