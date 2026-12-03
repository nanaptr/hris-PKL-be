<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CutiMirror
{
    private static function userId(?string $email): ?int
    {
        if (!$email) {
            return null;
        }
        $id = DB::table('users')->whereRaw('lower(email) = ?', [strtolower($email)])->value('id');

        return $id ? (int) $id : null;
    }

    private static function time($v): ?Carbon
    {
        if (!$v) {
            return null;
        }
        try {
            return is_numeric($v) && (float) $v > 1e11 ? Carbon::createFromTimestampMs((int) $v) : (AttendanceMirror::parseDate(preg_replace('/,.*$/', '', (string) $v)) ?: null);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function sync(array $d): void
    {
        $rid = (string) ($d['id'] ?? '');
        $email = strtolower((string) ($d['email'] ?? ''));
        $employee = $email ? DB::table('employees')->join('users', 'users.id', '=', 'employees.user_id')
            ->whereRaw('lower(users.email) = ?', [$email])->first(['employees.id', 'employees.user_id']) : null;
        if ($rid === '' || !$employee) {
            return;
        }

        // Periode: "18 Nov 2026 — 18 Nov 2026" atau startDate/endDate
        $start = $end = null;
        if (preg_match_all('/\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}/', (string) ($d['period'] ?? ''), $m) && count($m[0])) {
            $start = AttendanceMirror::parseDate($m[0][0]);
            $end = AttendanceMirror::parseDate($m[0][1] ?? $m[0][0]);
        }
        $start = $start ?: AttendanceMirror::parseDate($d['startDate'] ?? null);
        $end = $end ?: AttendanceMirror::parseDate($d['endDate'] ?? null) ?: $start;
        if (!$start) {
            return;
        }

        $raw = (string) ($d['status'] ?? 'Pending');
        $low = strtolower($raw);
        if ($raw === 'ACC HR Final') {
            $status = 'approved';
            $stage = 'done';
        } elseif (in_array($low, ['rejected', 'ditolak', 'cancelled', 'canceled'], true)) {
            $status = 'rejected';
            $stage = 'done';
        } elseif (str_contains($low, 'pending hr') || str_contains($low, 'approved')) {
            $status = 'pending';
            $stage = 'hr';
        } else {
            $status = 'pending';
            $stage = 'head';
        }

        $typeText = strtolower((string) ($d['leaveType'] ?? $d['type'] ?? 'tahunan'));
        $type = str_contains($typeText, 'sakit') ? 'sakit'
            : (str_contains($typeText, 'melahirkan') ? 'melahirkan'
            : (str_contains($typeText, 'berduka') ? 'berduka'
            : (str_contains($typeText, 'penting') ? 'alasan_penting'
            : (str_contains($typeText, 'bersama') ? 'bersama' : 'tahunan'))));
        $days = max((int) ($d['days'] ?? 0), 0);

        $notes = $d['rejectionReason'] ?? null;
        if (in_array($low, ['cancelled', 'canceled'], true)) {
            $notes = $notes ?: 'Dibatalkan oleh karyawan';
        }

        $row = [
            'id_karyawan' => $employee->id,
            'judul' => (string) ($d['title'] ?? $d['leaveType'] ?? 'Cuti'),
            'tanggal_mulai_cuti' => $start->toDateString(),
            'tanggal_selesai_cuti' => $end->toDateString(),
            'keterangan' => (string) ($d['reason'] ?? '-') ?: '-',
            'status' => $status,
            'type' => $type,
            'days' => $days,
            'days_deducted' => ($status === 'approved' && $type === 'tahunan') ? $days : 0,
            'approval_stage' => $stage,
            'head_approved_by' => self::userId($d['approvedByEmail'] ?? null),
            'head_approved_at' => self::time($d['approvedAt'] ?? null),
            'approved_by' => $status === 'approved' ? self::userId($d['hrApprovedByEmail'] ?? $d['approvedByEmail'] ?? null) : null,
            'approved_at' => $status === 'approved' ? self::time($d['hrApprovedAt'] ?? null) : null,
            'approval_notes' => $notes,
            'updated_at' => now(),
        ];

        $existing = DB::table('cuti')->where('record_id', $rid)->first(['id']);
        if ($existing) {
            DB::table('cuti')->where('id', $existing->id)->update($row);
        } else {
            DB::table('cuti')->insert($row + [
                'record_id' => $rid,
                'sisa_hari' => (int) DB::table('employees')->where('id', $employee->id)->value('sisa_cuti'),
                'created_at' => now(),
            ]);
        }
        // sisa_hari di baris ini = sisa cuti karyawan saat ini
        DB::table('cuti')->where('record_id', $rid)->update(['sisa_hari' => (int) DB::table('employees')->where('id', $employee->id)->value('sisa_cuti')]);
    }

    public static function remove(array $d): void
    {
        if (!empty($d['id'])) {
            DB::table('cuti')->where('record_id', (string) $d['id'])->delete();
        }
    }

    public static function syncAll(): int
    {
        $n = 0;
        foreach (DB::table('records')->where('collection', 'leaves')->get() as $r) {
            self::sync(json_decode($r->data, true) ?: []);
            $n++;
        }

        return $n;
    }
}
