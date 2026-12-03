<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Alur persetujuan cuti dan pinjaman ditegakkan server, supaya tidak bisa dilewati lewat API: Cuti
class ApprovalGuard
{
    public const LEAVE_PENDING = 'Pending';
    public const LEAVE_HR = 'Approved (Pending HR Final)';
    public const LEAVE_FINAL = 'ACC HR Final';

    // Isi pengajuan cuti yang tidak boleh diubah penyetuju (diambil dari data tersimpan)
    private const LEAVE_CONTENT = [
        'email', 'name', 'employee', 'empId', 'leaveType', 'type', 'title', 'period', 'days', 'startDate', 'endDate',
        'reason', 'approver', 'approverEmails', 'attachment', 'attachmentPath', 'attachmentMime', 'attachmentAt',
        'submittedAt', 'createdAt',
    ];

    // Isi pinjaman yang tidak boleh diubah siapa pun setelah diajukan
    private const LOAN_CONTENT = [
        'email', 'name', 'employee', 'empId', 'purpose', 'amount', 'tenor', 'monthly', 'reason', 'workflow',
        'skipHr', 'submittedAt', 'createdAt',
    ];

    // Angka pinjaman: hanya berubah lewat pembayaran (Finance / potong gaji sistem)
    private const LOAN_LEDGER = ['paid', 'remaining', 'paymentHistory'];

    // Data persetujuan yang hanya boleh diisi pada perpindahan tahap yang sah
    private const LEAVE_DECISION = [
        'approvedBy', 'approvedByEmail', 'approvedByRole', 'approvedAt', 'hrApprovedBy', 'hrApprovedByEmail',
        'hrApprovedAt', 'rejectionReason', 'rejectedBy', 'rejectedByEmail', 'rejectedAt',
    ];

    // Cuti

    /** Pengajuan cuti baru: status awal saja (Pending, atau langsung ke HR untuk pemohon tanpa atasan). */
    public static function newLeave(array $d, ?User $owner = null): array
    {
        $status = (string) ($d['status'] ?? self::LEAVE_PENDING);
        abort_unless(in_array($status, [self::LEAVE_PENDING, self::LEAVE_HR], true), 422,
            'Pengajuan cuti baru harus berstatus menunggu persetujuan.');
        // Langsung ke HR hanya bila pemohon memang tidak lewat atasan (sama dengan FE leaveSkipsApprover);
        // selain itu tetap menunggu atasan/PM.
        if ($status === self::LEAVE_HR && $owner && !self::skipsApprover($owner)) {
            $status = self::LEAVE_PENDING;
        }
        $d['status'] = $status;
        $keepAuto = $status === self::LEAVE_HR;
        foreach (self::LEAVE_DECISION as $k) {
            if ($keepAuto && in_array($k, ['approvedBy', 'approvedAt'], true)) continue;
            unset($d[$k]);
        }
        return $d;
    }

    /** Penyetuju (bukan pemohon) memproses cuti. */
    public static function leave(array $new, array $old, User $actor): array
    {
        $new = self::keep($new, $old, self::LEAVE_CONTENT);
        $from = (string) ($old['status'] ?? '');
        $to = (string) ($new['status'] ?? '');
        if ($from === $to) {
            return self::keep($new, $old, self::LEAVE_DECISION);
        }

        $role = $actor->role();
        $me = strtolower((string) $actor->email);
        $owner = strtolower((string) ($old['email'] ?? ''));
        // Siapa yang memutuskan dicatat dari akun login, bukan dari isian browser
        $stamp = function (array $n) use ($to, $me) {
            if ($to === 'Rejected') $n['rejectedByEmail'] = $me;
            elseif ($to === self::LEAVE_HR) $n['approvedByEmail'] = $me;
            elseif ($to === self::LEAVE_FINAL) $n['hrApprovedByEmail'] = $me;
            return $n;
        };
        if ($from === self::LEAVE_PENDING && in_array($to, [self::LEAVE_HR, 'Rejected'], true) && in_array($role, ['atasan', 'c_level'], true)) {
            abort_unless(self::isLeaveApprover($actor, $old, $owner), 403,
                'Pengajuan cuti ini tidak dialamatkan ke Anda. Hanya atasan/PM pemohon yang bisa memprosesnya.');
            return $stamp($new);
        }
        if ($role === 'hr' && (($from === self::LEAVE_HR && $to === self::LEAVE_FINAL)
                || ($to === 'Rejected' && in_array($from, [self::LEAVE_PENDING, self::LEAVE_HR], true)))) {
            return $stamp($new);
        }
        if ($from === self::LEAVE_PENDING && $to === self::LEAVE_FINAL) {
            abort(403, 'Cuti harus disetujui atasan/PM dulu sebelum ACC final HR.');
        }
        abort(403, 'Perubahan status cuti ini tidak diizinkan untuk peran Anda.');
    }

    /** Pemohon tanpa tahap atasan: persetujuan atasan dimatikan Admin, pemohon Finance, atau tidak ada atasan/PM di timnya. */
    public static function skipsApprover(User $owner): bool
    {
        if ((AppSettings::all()['requireLeaveApproval'] ?? true) === false) return true;
        if ($owner->role() === 'finance') return true;
        $mail = strtolower((string) $owner->email);
        $approvers = User::with('employee.position')->get()
            ->filter(fn (User $u) => strtolower((string) $u->email) !== $mail && in_array($u->role(), ['atasan', 'c_level'], true));
        foreach ($approvers as $a) {
            if (in_array($mail, AccessScope::teamEmails($a), true)) return false;
        }
        return true;
    }

    private static function isLeaveApprover(User $actor, array $leave, string $owner): bool
    {
        $me = strtolower((string) $actor->email);
        $addressed = array_map(fn ($e) => strtolower(trim((string) $e)), (array) ($leave['approverEmails'] ?? []));
        if ($addressed) {
            return in_array($me, $addressed, true);
        }
        return in_array($owner, AccessScope::teamEmails($actor), true);
    }

    // Pinjaman

    /** Pengajuan pinjaman baru oleh pemohon sendiri: nominal, batas gaji, satu pinjaman berjalan, tahap awal. */
    public static function newLoan(array $d, User $actor, string $owner): array
    {
        // Pengajuan baru selalu berstatus awal: tidak boleh langsung aktif/lunas atau sudah berisi pembayaran
        abort_unless(($d['status'] ?? 'Pending') === 'Pending' && (int) ($d['stageStep'] ?? 1) <= 2
            && empty($d['paymentHistory']) && (float) ($d['paid'] ?? 0) == 0, 403, 'Pengajuan pinjaman baru harus berstatus Pending.');
        $amount = $d['amount'] ?? null;
        abort_unless(is_numeric($amount) && (float) $amount > 0 && floor((float) $amount) == (float) $amount, 422,
            'Nominal pinjaman harus berupa angka rupiah lebih dari 0.');
        $amount = (int) $amount;

        // Tanpa nominal minimum: batasnya hanya kelipatan gaji (maxLoanMultiplier, bawaan 1x gaji)
        $s = AppSettings::all();

        $salary = self::salaryOf($owner);
        abort_if($salary <= 0, 422, 'Batas pinjaman dihitung dari gaji. Minta HR mengisi data gaji Anda dulu.');
        $multiplier = (float) ($s['maxLoanMultiplier'] ?? 1);
        $limit = (int) floor($salary * $multiplier);
        abort_if($amount > $limit, 422, 'Jumlah pinjaman melebihi batas maksimal ' . rtrim(rtrim(number_format($multiplier, 2, ',', '.'), '0'), ',')
            . 'x gaji (Rp ' . number_format($limit, 0, ',', '.') . ').');

        $open = DB::table('records')->where(['collection' => 'loans', 'owner_email' => $owner])->get(['data'])
            ->contains(fn ($r) => in_array((json_decode($r->data, true)['status'] ?? ''), ['Pending', 'ACTIVE'], true));
        abort_if($open, 422, 'Anda masih punya pinjaman yang berjalan atau menunggu keputusan. Pengajuan baru bisa dibuat setelah pinjaman itu selesai.');

        $tenor = max(1, (int) ($d['tenor'] ?? 1));
        $hr = $actor->role() === 'hr'; // pengajuan HR tidak diverifikasi HR sendiri: langsung ke Finance
        $monthly = (int) round($amount / $tenor);
        foreach (['paymentHistory', 'disbursedAt', 'nextPayrollDate', 'payoffRequest', 'hrApprovedBy', 'hrApprovedAt',
                     'financeApprovedBy', 'financeApprovedAt', 'rejectionReason', 'rejectedBy', 'rejectedAt'] as $k) {
            unset($d[$k]);
        }
        return array_merge($d, [
            'amount' => $amount,
            'tenor' => $tenor,
            'monthly' => $monthly,
            'status' => 'Pending',
            'stageStep' => $hr ? 2 : 1,
            'hrReview' => $hr ? 'Skipped' : 'Pending',
            'skipHr' => $hr,
            'financeReview' => $hr ? 'Pending' : '—',
            'paid' => 0,
            'remaining' => $amount,
            'nextInstallment' => $monthly,
        ]);
    }

    /** Pemohon mengubah pinjamannya sendiri: hanya membatalkan saat masih menunggu, atau mengajukan pelunasan. */
    public static function ownerLoan(array $new, array $old, string $me): array
    {
        $from = (string) ($old['status'] ?? '');
        $to = (string) ($new['status'] ?? $from);
        $out = $old;

        if ($to !== $from) {
            abort_unless($to === 'Cancelled' && $from === 'Pending', 403,
                $to === 'Cancelled' ? 'Pinjaman yang sudah diproses tidak bisa dibatalkan. Hubungi HR atau Finance.' : 'Status pengajuan tidak dapat diubah oleh pemohon.');
            $out['status'] = 'Cancelled';
            $out['cancelledAt'] = now()->toIso8601String();
            return $out;
        }
        foreach (array_merge(self::LOAN_LEDGER, ['stageStep', 'hrReview', 'financeReview', 'amount', 'tenor', 'monthly', 'nextInstallment', 'nextPayrollDate', 'disbursedAt']) as $f) {
            abort_unless(json_encode($new[$f] ?? null) === json_encode($old[$f] ?? null), 403, 'Data pinjaman tidak dapat diubah oleh pemohon.');
        }

        $po = $new['payoffRequest']['status'] ?? null;
        $poOld = $old['payoffRequest']['status'] ?? null;
        if ($po !== $poOld) {
            abort_unless($po === 'Pending', 403, 'Pelunasan harus dikonfirmasi Finance.');
            abort_unless($from === 'ACTIVE' && (float) ($old['remaining'] ?? 0) > 0, 422, 'Pelunasan hanya untuk pinjaman aktif yang masih punya sisa.');
            $out['payoffRequest'] = [
                'status' => 'Pending',
                'amount' => (float) $old['remaining'],
                'requestedAt' => (string) ($new['payoffRequest']['requestedAt'] ?? now()->toIso8601String()),
                'requestedBy' => $me,
            ];
        }
        return $out;
    }

    /** HR / Finance (bukan pemohon) memproses pinjaman. */
    public static function loan(array $new, array $old, User $actor): array
    {
        $new = self::keep($new, $old, self::LOAN_CONTENT);
        $role = $actor->role();
        $from = (string) ($old['status'] ?? '');
        $step = (int) ($old['stageStep'] ?? 1);
        $to = (string) ($new['status'] ?? $from);
        $newStep = (int) ($new['stageStep'] ?? $step);
        $ledgerChanged = self::changed($new, $old, self::LOAN_LEDGER);
        $poOld = $old['payoffRequest']['status'] ?? null;
        $po = $new['payoffRequest']['status'] ?? null;

        if ($from === 'Pending' && ($to !== $from || $newStep !== $step)) {
            abort_if($ledgerChanged, 422, 'Angka pinjaman tidak boleh berubah saat proses persetujuan.');
            if ($step === 1) {
                abort_unless($role === 'hr', 403, 'Tahap ini diverifikasi HR.');
                abort_unless(($to === 'Pending' && $newStep === 2) || $to === 'Rejected', 422, 'Perubahan tahap pinjaman tidak sah.');
                $new['stageStep'] = $to === 'Rejected' ? 1 : 2;
                $new['hrReview'] = $to === 'Rejected' ? 'Rejected' : 'Approved';
                $new['financeReview'] = $to === 'Rejected' ? ($old['financeReview'] ?? '—') : 'Pending';
            } else {
                abort_unless($role === 'finance', 403, 'Tahap ini disetujui dan dicairkan Finance.');
                abort_unless(($to === 'ACTIVE' && $newStep === 3) || $to === 'Rejected', 422, 'Perubahan tahap pinjaman tidak sah.');
                $new['stageStep'] = $to === 'Rejected' ? 2 : 3;
                $new['financeReview'] = $to === 'Rejected' ? 'Rejected' : 'Approved';
                if ($to === 'ACTIVE') {
                    $new['disbursedAt'] = $new['disbursedAt'] ?? now()->toDateString();
                }
            }
            $new = self::keep($new, $old, self::LOAN_LEDGER);
            unset($new['payoffRequest']);
            if (isset($old['payoffRequest'])) $new['payoffRequest'] = $old['payoffRequest'];
            return $new;
        }

        // Selain perpindahan tahap di atas, tahap/peninjauan tidak berubah
        $new = self::keep($new, $old, ['stageStep', 'hrReview', 'financeReview', 'disbursedAt']);

        if ($po !== $poOld) {
            abort_unless($role === 'finance' && $poOld === 'Pending' && in_array($po, ['Confirmed', 'Rejected'], true), 403,
                'Pelunasan hanya dikonfirmasi atau ditolak Finance.');
        }
        if ($to !== $from) {
            abort_unless($role === 'finance' && $from === 'ACTIVE' && $to === 'COMPLETED' && $ledgerChanged, 403,
                'Perubahan status pinjaman ini tidak diizinkan untuk peran Anda.');
        }
        if ($ledgerChanged) {
            abort_unless($role === 'finance' && $from === 'ACTIVE', 403, 'Angka pinjaman hanya bisa diubah Finance lewat pembayaran.');
            self::assertLedger($new, $old);
        } else {
            $new = self::keep($new, $old, ['nextInstallment', 'nextPayrollDate']);
        }
        if ($po === 'Confirmed' && $poOld === 'Pending') {
            abort_unless(($new['status'] ?? '') === 'COMPLETED', 422, 'Konfirmasi pelunasan harus melunasi seluruh sisa pinjaman.');
        }
        return $new;
    }

    /** Pembayaran hanya menambah riwayat; terbayar/sisa harus sesuai riwayat, lunas tepat saat sisa 0. */
    private static function assertLedger(array $new, array $old): void
    {
        $oldHist = array_values((array) ($old['paymentHistory'] ?? []));
        $newHist = array_values((array) ($new['paymentHistory'] ?? []));
        abort_unless(count($newHist) > count($oldHist)
            && json_encode(array_slice($newHist, 0, count($oldHist))) === json_encode($oldHist), 422,
            'Riwayat pembayaran pinjaman tidak boleh diubah atau dihapus, hanya ditambah.');
        $added = 0.0;
        foreach (array_slice($newHist, count($oldHist)) as $p) {
            $amt = (float) ($p['amount'] ?? 0);
            abort_unless($amt > 0, 422, 'Nominal pembayaran harus lebih dari 0.');
            $added += $amt;
        }
        $paid = (float) ($old['paid'] ?? 0) + $added;
        $remaining = (float) ($old['remaining'] ?? 0) - $added;
        abort_if($remaining < -0.5, 422, 'Pembayaran melebihi sisa pinjaman.');
        abort_unless(abs((float) ($new['paid'] ?? 0) - $paid) < 1 && abs((float) ($new['remaining'] ?? 0) - max(0, $remaining)) < 1, 422,
            'Terbayar dan sisa pinjaman tidak sesuai riwayat pembayaran.');
        $done = max(0, $remaining) < 1;
        abort_unless(($new['status'] ?? '') === ($done ? 'COMPLETED' : 'ACTIVE'), 422,
            $done ? 'Pinjaman yang sisanya 0 harus berstatus Lunas.' : 'Pinjaman yang masih bersisa tidak bisa ditandai Lunas.');
    }

    private static function salaryOf(string $email): float
    {
        $rec = DB::table('records')->where(['collection' => 'salaries', 'id' => $email])->value('data');
        $salary = $rec ? (float) (json_decode($rec, true)['salary'] ?? 0) : 0;
        if ($salary <= 0) {
            $salary = (float) DB::table('employee_salaries')
                ->join('employees', 'employees.id', '=', 'employee_salaries.employee_id')
                ->join('users', 'users.id', '=', 'employees.user_id')
                ->whereRaw('lower(users.email) = ?', [$email])
                ->value('employee_salaries.base_salary');
        }
        return $salary;
    }

    // util

    /** Salin nilai tersimpan untuk kunci-kunci ini (hapus bila sebelumnya tidak ada). */
    private static function keep(array $new, array $old, array $keys): array
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $old)) {
                $new[$k] = $old[$k];
            } else {
                unset($new[$k]);
            }
        }
        return $new;
    }

    private static function changed(array $new, array $old, array $keys): bool
    {
        foreach ($keys as $k) {
            if (json_encode($new[$k] ?? null) !== json_encode($old[$k] ?? null)) return true;
        }
        return false;
    }
}
