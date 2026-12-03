<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// Nomor karyawan (kolom employees.nik) berformat EMP-001, EMP-002
class EmployeeNik
{
    public const PREFIX = 'EMP-';
    public const PAD = 3;

    public static function format(int $number): string
    {
        return self::PREFIX . str_pad((string) $number, self::PAD, '0', STR_PAD_LEFT);
    }

    /** Angka dari 'EMP-014' -> 14; format lain -> null. */
    public static function number(?string $nik): ?int
    {
        return preg_match('/^' . preg_quote(self::PREFIX, '/') . '(\d+)$/i', trim((string) $nik), $m) ? (int) $m[1] : null;
    }

    /** Nomor berikutnya = nomor EMP terbesar + 1 (bukan jumlah karyawan, supaya tidak bentrok setelah ada yang dihapus). */
    public static function next(): string
    {
        $max = 0;
        foreach (DB::table('employees')->whereNotNull('nik')->pluck('nik') as $nik) {
            $max = max($max, self::number($nik) ?? 0);
        }

        return self::format($max + 1);
    }

    /** Kunci tabel selama transaksi berjalan supaya dua penambahan bersamaan tidak mendapat nomor yang sama. */
    public static function lock(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE employees IN SHARE ROW EXCLUSIVE MODE');
        }
    }
}
