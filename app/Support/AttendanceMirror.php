<?php

namespace App\Support;

use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceMirror
{
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7,
        'agu' => 8, 'aug' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12,
    ];

    public static function parseDate(?string $raw): ?Carbon
    {
        $raw = strtolower(trim(str_replace(',', '', (string) $raw)));
        if (preg_match('/^(\d{1,2})\s+([a-z]{3})[a-z]*\s+(\d{4})$/', $raw, $m) && isset(self::MONTHS[$m[2]])) {
            return Carbon::create((int) $m[3], self::MONTHS[$m[2]], (int) $m[1], 0, 0, 0);
        }
        try {
            return $raw !== '' ? Carbon::parse($raw)->startOfDay() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function time(?string $hhmm): ?string
    {
        $hhmm = trim((string) $hhmm);
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $hhmm, $m)) {
            return null;
        }

        return sprintf('%02d:%02d:00', $m[1], $m[2]);
    }

    private static function employeeId(?string $email): ?int
    {
        if (!$email) {
            return null;
        }
        $id = DB::table('employees')
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->whereRaw('lower(users.email) = ?', [strtolower($email)])
            ->value('employees.id');

        return $id ? (int) $id : null;
    }

    public static function sync(array $d): void
    {
        $employeeId = self::employeeId($d['email'] ?? null);
        $date = self::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
        $in = self::time($d['clockIn'] ?? null);
        if (!$employeeId || !$date || !$in) {
            return;
        }

        $day = $date->toDateString();
        $existing = DB::table('attendances')->where(['employee_id' => $employeeId, 'date' => $day])->first();
        // Hari yang sudah berstatus cuti/izin/sakit tidak ditimpa
        if ($existing && in_array($existing->status, Attendance::LEAVE_STATUSES, true)) {
            return;
        }

        $out = self::time($d['clockOut'] ?? null);
        $outside = ($d['isWithinRadius'] ?? true) === false || !empty($d['isOutside']);
        $late = ($d['status'] ?? '') === 'Late';
        $forgot = !empty($d['forgotClockOut']);

        $early = false;
        if ($out && !$forgot) {
            $minutes = Carbon::parse($in)->diffInMinutes(Carbon::parse($out), false);
            $early = $minutes < ((float) config('hris.attendance.min_work_hours', 9)) * 60;
        }

        $notes = trim((string) ($d['lateReason'] ?? '')) !== '' ? 'Terlambat: ' . trim($d['lateReason']) : '';
        $outsideNote = trim((string) ($d['outsideReason'] ?? ''));
        $notes = trim(implode(' · ', array_filter([$outsideNote, $notes])));
        if ($notes === '') {
            $notes = trim((string) ($d['reason'] ?? '')) ?: null;
        }

        $row = [
            'check_in_time' => $in,
            'check_out_time' => $out,
            'check_in_notes' => $notes,
            'check_in_location' => is_numeric($d['latitude'] ?? null) && is_numeric($d['longitude'] ?? null)
                ? json_encode(['latitude' => (float) $d['latitude'], 'longitude' => (float) $d['longitude']])
                : ($existing->check_in_location ?? null),
            'check_in_distance' => is_numeric($d['distanceMeters'] ?? null) ? (int) $d['distanceMeters'] : ($existing->check_in_distance ?? null),
            'check_out_notes' => $out ? (trim((string) ($d['remark'] ?? '')) ?: null) : null,
            'status' => $late ? 'late' : ($early ? 'early leaving' : 'present'),
            'work_type' => $outside ? 'remote' : 'office',
            'work_duration' => ($d['duration'] ?? null) && $d['duration'] !== '—' ? $d['duration'] : null,
            'check_in_outside_radius' => $outside,
            'is_late' => $late,
            'is_early_leave' => $early,
            'is_late_checkout' => $forgot,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('attendances')->where('id', $existing->id)->update($row);
        } else {
            DB::table('attendances')->insert($row + [
                'employee_id' => $employeeId,
                'date' => $day,
                'check_out_location' => null,
                'check_out_outside_radius' => false,
                'is_overtime' => false,
                'created_at' => now(),
            ]);
        }
    }

    public static function remove(array $d): void
    {
        $employeeId = self::employeeId($d['email'] ?? null);
        $date = self::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
        if ($employeeId && $date) {
            DB::table('attendances')
                ->where(['employee_id' => $employeeId, 'date' => $date->toDateString()])
                ->whereNotIn('status', Attendance::LEAVE_STATUSES)
                ->delete();
        }
    }

    /** Alfa (lihat AbsentMarker): baris status 'absent' bila hari itu belum punya baris apa pun. */
    public static function markAbsent(array $d): void
    {
        $employeeId = self::employeeId($d['email'] ?? null);
        $date = self::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
        if (!$employeeId || !$date) {
            return;
        }
        $day = $date->toDateString();
        if (DB::table('attendances')->where(['employee_id' => $employeeId, 'date' => $day])->exists()) {
            return;
        }
        DB::table('attendances')->insert([
            'employee_id' => $employeeId,
            'date' => $day,
            'status' => 'absent',
            'check_in_notes' => $d['remark'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function removeAbsent(array $d): void
    {
        $employeeId = self::employeeId($d['email'] ?? null);
        $date = self::parseDate($d['rawDate'] ?? ($d['date'] ?? null));
        if ($employeeId && $date) {
            DB::table('attendances')->where(['employee_id' => $employeeId, 'date' => $date->toDateString(), 'status' => 'absent'])->delete();
        }
    }

    /** Salin semua catatan di records ke attendances (satu kali / pemulihan). */
    public static function syncAll(): int
    {
        $n = 0;
        foreach (DB::table('records')->where('collection', 'attendance')->get() as $r) {
            self::sync(json_decode($r->data, true) ?: []);
            $n++;
        }

        return $n;
    }
}
