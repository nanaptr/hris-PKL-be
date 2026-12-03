<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class AbsentMarker
{
    public const START = '2026-11-01';
    public const REMARK = 'Alfa — tidak Clock In dan tidak mengajukan cuti/izin/sakit';
    /** Status pengajuan cuti yang membebaskan dari Alfa (ditolak/dibatalkan tidak). */
    public const EXCUSE_STATUSES = ['Pending', 'Approved (Pending HR Final)', 'ACC HR Final'];

    private const DEPARTMENT_OF = ['Operational' => 'Ops', 'Administration' => 'Admin'];

    public static function tz(): string
    {
        return config('hris.timezone', 'Asia/Jakarta');
    }

    public static function isSystemAbsent(array $d): bool
    {
        return !empty($d['isSystemAbsent']);
    }

    private static function hasClockIn(array $d): bool
    {
        return (bool) preg_match('/^\d{1,2}[:.]\d{2}$/', trim((string) ($d['clockIn'] ?? '')));
    }

    /** Tanggal (Y-m-d) => true dari daftar libur. */
    public static function holidays(): array
    {
        return DB::table('holidays')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->flip()->all();
    }

    public static function isWorkday(Carbon $day, array $holidays): bool
    {
        return !$day->isWeekend() && !isset($holidays[$day->toDateString()]);
    }

    /** Hari (Y-m-d => true) yang tertutup pengajuan cuti berstatus menunggu/disetujui milik $email. */
    public static function excusedDays(string $email): array
    {
        $out = [];
        $rows = DB::table('records')->where('collection', 'leaves')->whereRaw('lower(owner_email) = ?', [strtolower($email)])->pluck('data');
        foreach ($rows as $json) {
            $l = json_decode($json, true) ?: [];
            if (!in_array($l['status'] ?? '', self::EXCUSE_STATUSES, true)) {
                continue;
            }
            [$a, $b] = self::leaveRange($l);
            if (!$a || !$b || $b->lt($a)) {
                continue;
            }
            foreach (CarbonPeriod::create($a, $b) as $day) {
                $out[$day->toDateString()] = true;
            }
        }

        return $out;
    }

    /** Hari (Y-m-d => true) yang punya Clock In milik $email. */
    public static function presentDays(string $email): array
    {
        $out = [];
        $rows = DB::table('records')->where('collection', 'attendance')->whereRaw('lower(owner_email) = ?', [strtolower($email)])->pluck('data');
        foreach ($rows as $json) {
            $d = json_decode($json, true) ?: [];
            if (!self::hasClockIn($d)) {
                continue;
            }
            $day = AttendanceMirror::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
            if ($day) {
                $out[$day->toDateString()] = true;
            }
        }

        return $out;
    }

    /** Rentang cuti dari startDate/endDate (Y-m-d) atau teks periode "19 Nov 2026 — 21 Nov 2026" (data lama). */
    public static function leaveRange(array $l): array
    {
        $tz = self::tz();
        $iso = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('Y-m-d', $v, $tz)->startOfDay() : null;
        $a = $iso($l['startDate'] ?? null);
        $b = $iso($l['endDate'] ?? null);
        if ((!$a || !$b) && preg_match_all('/(\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})/', (string) ($l['period'] ?? ''), $m)) {
            $a = $a ?: AttendanceMirror::parseDate($m[1][0]);
            $b = $b ?: AttendanceMirror::parseDate($m[1][count($m[1]) - 1]);
        }

        return [$a, $b];
    }

    /** Karyawan yang dipantau: [email, employee, position, division, join_date, aktif?, admin?] */
    private static function people(?string $email): array
    {
        $q = DB::table('employees')
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->leftJoin('positions', 'positions.id', '=', 'employees.position_id')
            ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
            ->select('employees.id', 'employees.name', 'employees.join_date', 'users.email', 'positions.name as position', 'divisions.name as division');
        if ($email !== null) {
            $q->whereRaw('lower(users.email) = ?', [strtolower($email)]);
        }
        $admins = config('hris.roles.admin', ['admin', 'it administrator']);
        $out = [];
        foreach ($q->get() as $e) {
            $mail = strtolower((string) $e->email);
            if ($mail === '') {
                continue;
            }
            $meta = DB::table('records')->where(['collection' => 'employeeMeta', 'id' => $mail])->value('data');
            $meta = $meta ? (json_decode($meta, true) ?: []) : [];
            $out[] = [
                'email' => $mail,
                'emp' => $e,
                'meta' => $meta,
                'active' => ($meta['status'] ?? 'Active') !== 'Inactive',
                'admin' => in_array(strtolower((string) $e->position), $admins, true),
            ];
        }

        return $out;
    }

    private static function record(array $p, Carbon $day): array
    {
        $e = $p['emp'];
        $raw = $day->format('d M Y');
        $d = [
            'id' => 'alfa-' . $e->id . '-' . $day->format('Ymd'),
            'date' => $raw,
            'rawDate' => $raw,
            'dayOfWeek' => $day->format('D'),
            'email' => $p['email'],
            'name' => (string) $e->name,
            'role' => (string) ($e->position ?? ''),
            'department' => (string) ($p['meta']['department'] ?? (self::DEPARTMENT_OF[$e->division] ?? ($e->division ?? ''))),
            'clockIn' => '—',
            'clockOut' => '—',
            'duration' => '—',
            'location' => '—',
            'isWithinRadius' => null,
            'isOutside' => false,
            'status' => 'Absent',
            'absentType' => 'Alfa',
            'isSystemAbsent' => true,
            'remark' => self::REMARK,
            'markedAt' => Carbon::now(self::tz())->toIso8601String(),
        ];

        return RecordNames::stamp('attendance', $p['email'], $d);
    }

    /**
     * Samakan catatan Alfa dengan aturan. $email null = semua karyawan.
     * $includeToday: hari ini ikut dicatat (jadwal akhir hari 23:59); selain itu sampai kemarin.
     * Mengembalikan ['created' => n, 'removed' => m].
     */
    public static function reconcile(?string $email = null, bool $includeToday = false): array
    {
        $tz = self::tz();
        $today = Carbon::now($tz)->startOfDay();
        $to = $includeToday ? $today : $today->copy()->subDay();
        $holidays = self::holidays();
        $created = $removed = 0;

        foreach (self::people($email) as $p) {
            $mail = $p['email'];
            $from = Carbon::createFromFormat('Y-m-d', self::START, $tz)->startOfDay();
            $join = !empty($p['emp']->join_date) ? Carbon::parse(substr((string) $p['emp']->join_date, 0, 10), $tz)->startOfDay() : null;
            if ($join && $join->gt($from)) {
                $from = $join;
            }
            $tracked = $p['active'] && !$p['admin'];
            $excused = $tracked ? self::excusedDays($mail) : [];

            // Catatan absensi orang ini per tanggal
            $byDay = [];
            foreach (DB::table('records')->where('collection', 'attendance')->whereRaw('lower(owner_email) = ?', [$mail])->get(['id', 'data']) as $r) {
                $d = json_decode($r->data, true) ?: [];
                $day = AttendanceMirror::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
                if ($day) {
                    $byDay[$day->toDateString()][] = ['id' => $r->id, 'd' => $d];
                }
            }

            // Hapus Alfa yang tidak berlaku lagi
            foreach ($byDay as $key => $list) {
                $real = array_filter($list, fn ($x) => !self::isSystemAbsent($x['d']));
                $keptAlfa = false;
                foreach ($list as $x) {
                    if (!self::isSystemAbsent($x['d'])) {
                        continue;
                    }
                    $day = Carbon::createFromFormat('Y-m-d', $key, $tz)->startOfDay();
                    $invalid = !$tracked || $real || isset($excused[$key]) || !self::isWorkday($day, $holidays) || $day->lt($from) || $keptAlfa;
                    if ($invalid) {
                        DB::table('records')->where(['collection' => 'attendance', 'id' => $x['id']])->delete();
                        AttendanceMirror::removeAbsent($x['d']);
                        $removed++;
                    } else {
                        $keptAlfa = true;
                    }
                }
            }

            if (!$tracked || $from->gt($to)) {
                continue;
            }
            // Buat Alfa untuk hari kerja tanpa catatan apa pun dan tanpa pengajuan cuti
            foreach (CarbonPeriod::create($from, $to) as $day) {
                $key = $day->toDateString();
                if (isset($byDay[$key]) || isset($excused[$key]) || !self::isWorkday($day, $holidays)) {
                    continue;
                }
                $d = self::record($p, $day);
                DB::table('records')->updateOrInsert(
                    ['collection' => 'attendance', 'id' => $d['id']],
                    ['owner_email' => $mail, 'data' => json_encode($d), 'updated_at' => now(), 'created_at' => now()]
                );
                AttendanceMirror::markAbsent($d);
                $created++;
            }
        }

        return ['created' => $created, 'removed' => $removed];
    }

    /** Dipanggil dari alur lain: jangan sampai kegagalan di sini menggagalkan penyimpanan utama. */
    public static function safeReconcile(?string $email = null): void
    {
        try {
            self::reconcile($email);
        } catch (\Throwable $e) {
            \Log::warning('Penandaan Alfa gagal: ' . $e->getMessage());
        }
    }
}
