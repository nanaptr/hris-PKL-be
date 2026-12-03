<?php

namespace App\Support;

use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Support\Facades\File;

// Daftar tugas terjadwal (satu sumber untuk Kernel dan susulan) + catatan kapan terakhir berhasil jalan
class ScheduledJobs
{
    /** Tunggu sebentar setelah jam jadwal supaya jadwal normal selesai dulu (tidak dobel). */
    public const GRACE_MINUTES = 10;
    /** Tugas yang terlewat lebih lama dari ini tidak disusulkan lagi. */
    public const MAX_CATCH_UP_DAYS = 40;

    /**
     * key => [perintah jadwal, cron (zona config('hris.timezone')), perintah susulan].
     * Urutan tugas harian penting (berjalan berurutan): tutup absensi -> catat Alfa -> potong cicilan -> samakan sisa cuti.
     */
    public static function all(): array
    {
        return [
            // CUT-11: reset saldo di hari pertama tahun baru
            'reset-cuti' => ['cuti:reset-cuti', '59 23 1 1 *', 'cuti:reset-cuti'],
            // CUT-12: pengingat cuti hangus selama Desember (tgl 1, 15, 25)
            'december-reminder' => ['cuti:december-reminder', '59 23 1,15,25 12 *', 'cuti:december-reminder'],
            'prune-tokens' => ['auth:prune-expired-tokens', '59 23 * * 0', 'auth:prune-expired-tokens'],
            // Hari libur nasional & cuti bersama dari Google Calendar tiap Senin (hanya menambah tanggal baru)
            'holidays' => ['holidays:sync-google', '59 23 * * 1', 'holidays:sync-google'],
            // Jadwal 23:59 ikut menutup catatan hari itu; susulan (keesokan harinya) cukup menutup hari-hari sebelumnya
            'auto-clockout' => ['attendance:auto-clockout --today', '59 23 * * *', 'attendance:auto-clockout'],
            // Alfa: hari kerja tanpa Clock In dan tanpa pengajuan cuti/sakit (jadwal 23:59 ikut mencatat hari itu)
            'mark-absent' => ['attendance:mark-absent --today', '59 23 * * *', 'attendance:mark-absent'],
            'loan-payroll' => ['loans:process-payroll', '59 23 * * *', 'loans:process-payroll'],
            'sync-balance' => ['cuti:sync-balance', '59 23 * * *', 'cuti:sync-balance'],
        ];
    }

    private static function path(): string
    {
        return storage_path('app/scheduler-state.json');
    }

    public static function state(): array
    {
        try {
            $s = json_decode((string) @File::get(self::path()), true);
            return is_array($s) ? $s : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function lastRun(string $key): ?Carbon
    {
        $v = self::state()[$key] ?? null;
        return $v ? Carbon::parse($v) : null;
    }

    public static function markRan(string $key, ?Carbon $at = null): void
    {
        $s = self::state();
        $s[$key] = ($at ?: now())->toIso8601String();
        File::put(self::path(), json_encode($s, JSON_PRETTY_PRINT), true);
    }

    /** Jam jadwal terakhir yang sudah lewat (zona HRIS). */
    public static function previousDue(string $cron, Carbon $now): Carbon
    {
        $tz = config('hris.timezone');
        $prev = (new CronExpression($cron))->getPreviousRunDate($now->copy()->setTimezone($tz), 0, true, $tz);
        return Carbon::instance($prev);
    }

    // Apakah tugas perlu disusulkan sekarang
    public static function needsCatchUp(string $key, string $cron, ?Carbon $last, Carbon $now): bool
    {
        $due = self::previousDue($cron, $now);
        if ($now->lt($due->copy()->addMinutes(self::GRACE_MINUTES))) {
            return false; // jadwal normal masih (atau baru saja) berjalan
        }
        if ($due->lt($now->copy()->subDays(self::MAX_CATCH_UP_DAYS))) {
            return false;
        }
        if ($last === null) {
            return $key !== 'december-reminder' && $due->gte($now->copy()->subDays(2));
        }
        return $last->lt($due);
    }
}
