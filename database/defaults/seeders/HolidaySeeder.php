<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Libur nasional + cuti bersama 2025-2027.
 * Sumber: database/data/holidays.json (isinya identik dengan tabel holidays saat ini, 77 tanggal).
 * Setiap tanggal bertipe cuti-bersama juga dicatat di collective_leaves (belum dipotong dari saldo cuti).
 */
class HolidaySeeder extends Seeder
{
    // Tanggal yang sengaja dihapus Admin/HR agar tidak ditambahkan lagi oleh sinkron Google Calendar
    public const EXCLUSIONS = ['2026-12-30'];

    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/holidays.json')), true) ?: [];
        $now = now();
        $holidays = [];
        $collective = [];

        foreach ($rows as $r) {
            if (empty($r['date']) || empty($r['name'])) {
                continue;
            }
            $type = ($r['type'] ?? 'nasional') === 'cuti-bersama' ? 'cuti-bersama' : 'nasional';

            $holidays[] = ['date' => $r['date'], 'name' => $r['name'], 'type' => $type, 'created_at' => $now, 'updated_at' => $now];
            if ($type === 'cuti-bersama') {
                $collective[] = ['date' => $r['date'], 'name' => $r['name'], 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::table('holidays')->insertOrIgnore($holidays);
        DB::table('collective_leaves')->insertOrIgnore($collective);

        foreach (self::EXCLUSIONS as $date) {
            DB::table('records')->insertOrIgnore([
                'collection' => 'holidayExclusions',
                'id' => $date,
                'data' => json_encode(['id' => $date]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
