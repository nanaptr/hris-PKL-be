<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Pengajuan lembur (koleksi records 'overtime')
class OvertimeGuard
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    /** Batas tanggal pengajuan: paling lama 7 hari setelah lembur, paling cepat 30 hari sebelumnya. */
    public const DAYS_BACK = 7;
    public const DAYS_AHEAD = 30;

    public static function write(array $d, ?array $old, string $owner, User $actor, ?Carbon $now = null): array
    {
        $now = ($now ?: now(config('hris.timezone')))->copy();
        $me = strtolower((string) $actor->email);

        if ($owner === $me) {
            return $old ? self::ownerUpdate($d, $old, $now) : self::create($d, $owner, $now);
        }
        abort_unless($old, 403, 'Pengajuan lembur hanya bisa dibuat oleh karyawan yang bersangkutan.');

        return self::decide($d, $old, $owner, $actor, $now);
    }

    private static function create(array $d, string $owner, Carbon $now): array
    {
        $date = self::parseDate((string) ($d['date'] ?? ''));
        abort_unless($date, 422, 'Tanggal lembur tidak valid.');
        $today = $now->copy()->startOfDay();
        abort_if($date->lt($today->copy()->subDays(self::DAYS_BACK)), 422,
            'Lembur hanya bisa diajukan paling lambat ' . self::DAYS_BACK . ' hari setelah tanggal lembur.');
        abort_if($date->gt($today->copy()->addDays(self::DAYS_AHEAD)), 422,
            'Lembur hanya bisa diajukan paling cepat ' . self::DAYS_AHEAD . ' hari sebelumnya.');

        $start = self::hm($d['start'] ?? null);
        $end = self::hm($d['end'] ?? null);
        abort_unless($start && $end, 422, 'Jam mulai dan jam selesai lembur wajib diisi (format JJ:MM).');
        $minutes = self::minutes($end) - self::minutes($start);
        abort_if($minutes < 30, 422, 'Jam selesai lembur harus minimal 30 menit setelah jam mulai.');

        // Hari kerja (Senin-Jumat, bukan hari libur): lembur harus di luar jam kerja
        $holiday = DB::table('holidays')->where('date', $date->toDateString())->value('name');
        $workday = !$date->isWeekend() && !$holiday;
        if ($workday) {
            $s = AppSettings::all();
            $ws = self::hm(str_replace('.', ':', (string) $s['workStartTime']));
            $we = self::hm(str_replace('.', ':', (string) $s['workEndTime']));
            $overlap = self::minutes($start) < self::minutes($we) && self::minutes($end) > self::minutes($ws);
            abort_if($overlap, 422, "Lembur di hari kerja harus di luar jam kerja ({$ws}–{$we}).");
        }

        $task = trim((string) ($d['task'] ?? ''));
        abort_if(mb_strlen($task) < 10, 422, 'Uraian pekerjaan lembur wajib diisi (minimal 10 karakter).');

        $dup = DB::table('records')->where(['collection' => 'overtime', 'owner_email' => $owner])
            ->where('id', '!=', (string) ($d['id'] ?? ''))
            ->whereRaw("data->>'date' = ?", [$date->toDateString()])
            ->get(['data'])
            ->contains(fn ($r) => in_array(json_decode($r->data, true)['status'] ?? null, ['Pending', 'Approved'], true));
        abort_if($dup, 422, 'Sudah ada pengajuan lembur aktif di tanggal ini.');

        $user = User::whereRaw('lower(email) = ?', [$owner])->first();
        $approvers = self::approversFor($owner);

        return [
            'id' => $d['id'] ?? null,
            'email' => $owner,
            'name' => $user?->employee?->name ?: ($d['name'] ?? $owner),
            'department' => $d['department'] ?? null,
            'date' => $date->toDateString(),
            'start' => $start,
            'end' => $end,
            'minutes' => $minutes,
            'hours' => round($minutes / 60, 2),
            'dayType' => $workday ? 'Hari kerja' : ($holiday ? "Hari libur ({$holiday})" : 'Akhir pekan'),
            'task' => $task,
            'status' => 'Pending',
            'approverEmails' => $approvers['emails'],
            'approverRole' => $approvers['role'],
            'submittedAt' => $now->toIso8601String(),
        ];
    }

    private static function ownerUpdate(array $d, array $old, Carbon $now): array
    {
        $new = $d['status'] ?? ($old['status'] ?? null); // tanpa status = tidak ada perubahan status
        if ($new === ($old['status'] ?? null)) {
            return $old; // pemohon tidak bisa mengubah isi pengajuan
        }
        abort_unless($new === 'Cancelled' && ($old['status'] ?? null) === 'Pending', 403,
            'Pengajuan lembur hanya bisa dibatalkan selama masih menunggu persetujuan.');

        return array_merge($old, ['status' => 'Cancelled', 'cancelledAt' => $now->toIso8601String()]);
    }

    private static function decide(array $d, array $old, string $owner, User $actor, Carbon $now): array
    {
        $new = $d['status'] ?? ($old['status'] ?? null); // tanpa status = tidak ada perubahan status
        if ($new === ($old['status'] ?? null)) {
            return $old; // tidak ada keputusan baru; isi pengajuan tidak bisa diubah penyetuju
        }
        abort_unless(($old['status'] ?? null) === 'Pending', 422, 'Pengajuan lembur ini sudah diproses.');
        abort_unless(in_array($new, ['Approved', 'Rejected'], true), 422, 'Keputusan lembur harus disetujui atau ditolak.');
        abort_unless(in_array(strtolower((string) $actor->email), self::approversFor($owner)['emails'], true), 403,
            'Anda bukan penyetuju lembur karyawan ini.');
        $note = trim((string) ($d['reviewNote'] ?? ''));
        abort_if($new === 'Rejected' && mb_strlen($note) < 5, 422, 'Alasan penolakan wajib diisi (minimal 5 karakter).');

        return array_merge($old, [
            'status' => $new,
            'reviewNote' => $note,
            'reviewedBy' => $actor->employee?->name ?: $actor->email,
            'reviewedByEmail' => strtolower((string) $actor->email),
            'reviewedRole' => $actor->role() === 'hr' ? 'HR' : 'Atasan',
            'reviewedAt' => $now->toIso8601String(),
        ]);
    }

    /**
     * Penyetuju lembur seorang karyawan: atasan/PM/C-level di divisinya (bukan dirinya sendiri).
     * Divisi tanpa atasan (mis. HR, Finance): HR selain pemohon.
     *
     * @return array{emails: array<string>, role: string}
     */
    public static function approversFor(string $owner): array
    {
        $user = User::whereRaw('lower(email) = ?', [strtolower($owner)])->first();
        $division = $user?->employee?->division_id;
        $users = User::with('employee.position')->get()->filter(fn (User $u) => strtolower((string) $u->email) !== strtolower($owner));

        $atasan = $division
            ? $users->filter(fn (User $u) => $u->employee && $u->employee->division_id === $division && in_array($u->role(), ['atasan', 'c_level'], true))
            : collect();
        if ($atasan->isNotEmpty()) {
            return ['emails' => $atasan->map(fn ($u) => strtolower((string) $u->email))->values()->all(), 'role' => 'Atasan'];
        }

        return ['emails' => $users->filter(fn (User $u) => $u->role() === 'hr')->map(fn ($u) => strtolower((string) $u->email))->values()->all(), 'role' => 'HR'];
    }

    private static function parseDate(string $raw): ?Carbon
    {
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $raw, config('hris.timezone'));
        } catch (\Throwable $e) {
            return null;
        }

        return $d && $d->toDateString() === $raw ? $d : null;
    }

    private static function hm($t): ?string
    {
        if (!preg_match('/^(\d{1,2})[:.](\d{2})$/', trim((string) $t), $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    private static function minutes(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm));

        return $h * 60 + $m;
    }
}
