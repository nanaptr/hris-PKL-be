<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Sinkron hari libur nasional dan cuti bersama dari Google Calendar "Hari libur di Indonesia" (iCal publik).
 * Aturannya sama dengan scripts/sync-holidays.mjs di frontend: hanya acara berdeskripsi "Hari libur nasional";
 * judul berawalan "Cuti Bersama" dicatat sebagai cuti bersama, selebihnya libur nasional.
 * Hanya MENAMBAH tanggal yang belum ada: perubahan manual Admin/HR tidak tertimpa, dan tanggal yang sengaja dihapus
 * (tercatat di holidayExclusions) tidak ditambahkan lagi.
 */
class GoogleHolidays
{
    public static function sync(): array
    {
        $res = Http::timeout(25)->get(config('hris.holidays.ical_url'));
        if (!$res->successful()) {
            throw new \RuntimeException('Gagal mengambil kalender Google (HTTP ' . $res->status() . ').');
        }

        $text = preg_replace('/\r?\n[ \t]/', '', $res->body()); // sambungkan baris lanjutan iCal
        $fromYear = (int) now()->year - 1;
        $excluded = DB::table('records')->where('collection', 'holidayExclusions')->pluck('id')->flip();
        $fetched = 0;
        $added = 0;
        $skipped = 0;

        foreach (array_slice(explode('BEGIN:VEVENT', $text), 1) as $block) {
            if (!preg_match('/DTSTART;VALUE=DATE:(\d{4})(\d{2})(\d{2})/', $block, $d) || !preg_match('/SUMMARY:(.*)/', $block, $n)) {
                continue;
            }
            if (!preg_match('/DESCRIPTION:(.*)/', $block, $desc) || !preg_match('/Hari libur nasional/i', $desc[1])) {
                continue;
            }
            if ((int) $d[1] < $fromYear) {
                continue;
            }
            $fetched++;
            $date = "{$d[1]}-{$d[2]}-{$d[3]}";
            $name = trim(str_replace('\\,', ',', $n[1]));
            $type = preg_match('/^Cuti Bersama/i', $name) ? 'cuti-bersama' : 'nasional';

            if (isset($excluded[$date])) {
                $skipped++;
                continue;
            }
            if (DB::table('holidays')->where('date', $date)->exists()) {
                continue;
            }
            DB::table('holidays')->insert(['date' => $date, 'name' => $name, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            if ($type === 'cuti-bersama') {
                \App\Models\CollectiveLeave::firstOrCreate(['date' => $date], ['name' => $name]);
            }
            $added++;
        }

        return ['fetched' => $fetched, 'added' => $added, 'skipped_excluded' => $skipped];
    }
}
