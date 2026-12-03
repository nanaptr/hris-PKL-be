<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Lupa Clock Out: catatan hari sebelumnya yang belum Clock Out ditutup server dengan jam pulang dari Pengaturan
class ForgotClockOut
{
    public const REMARK_PREFIX = 'Direset oleh sistem — tidak melakukan Clock Out';

    /** Isi Clock Out dan durasi untuk satu catatan (data mentah dari tabel records). */
    public static function close(array $d): array
    {
        $end = AppSettings::all()['workEndTime'] ?? '17:30';
        $end = str_pad(str_replace('.', ':', (string) $end), 5, '0', STR_PAD_LEFT);
        $in = str_pad(str_replace('.', ':', trim((string) ($d['clockIn'] ?? ''))), 5, '0', STR_PAD_LEFT);
        $min = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        // Clock In setelah jam pulang: durasi 0 (Clock Out disamakan dengan Clock In)
        $out = $min($in) >= $min($end) ? $in : $end;
        $worked = max(0, $min($out) - $min($in));

        $d['clockOut'] = $out;
        $d['clockOutDate'] = $d['rawDate'] ?? ($d['date'] ?? null);
        $d['forgotClockOut'] = true;
        $d['isSystemClockOut'] = true;
        $d['duration'] = sprintf('%02dh %02dm', intdiv($worked, 60), $worked % 60);
        $d['remark'] = self::REMARK_PREFIX . " (durasi dihitung sampai jam pulang {$out})";
        unset($d['clockOutServerAt'], $d['clockOutDeviceTime']);

        return $d;
    }

    /** Catatan lama (sebelum hari ini) yang masih terbuka, atau sudah ditutup sistem tanpa durasi. */
    public static function needsClosing(array $d, string $today, bool $includeToday = false): bool
    {
        $in = trim((string) ($d['clockIn'] ?? ''));
        $out = trim((string) ($d['clockOut'] ?? ''));
        $open = $out === '' || $out === '—' || $out === '-';
        $closedWithoutDuration = !empty($d['isSystemClockOut']) && trim((string) ($d['duration'] ?? '')) === '—';
        $date = AttendanceMirror::parseDate($d['rawDate'] ?? ($d['date'] ?? null));

        $due = $includeToday ? $date && $date->toDateString() <= $today : $date && $date->toDateString() < $today;

        return ($open || $closedWithoutDuration) && preg_match('/^\d{1,2}[:.]\d{2}$/', $in) && $due;
    }

    // Tutup semua catatan yang perlu (atau satu catatan bila $id diisi)
    public static function run(?string $id = null, bool $includeToday = false): int
    {
        $today = Carbon::now(config('hris.timezone'))->toDateString();
        $q = DB::table('records')->where('collection', 'attendance');
        if ($id !== null) {
            $q->where('id', $id);
        }
        $n = 0;
        foreach ($q->get() as $r) {
            $d = json_decode($r->data, true) ?: [];
            if (!self::needsClosing($d, $today, $includeToday)) {
                continue;
            }
            $d = self::close($d);
            DB::table('records')->where(['collection' => 'attendance', 'id' => $r->id])
                ->update(['data' => json_encode($d), 'updated_at' => now()]);
            AttendanceMirror::sync($d);
            $n++;
        }

        return $n;
    }
}
