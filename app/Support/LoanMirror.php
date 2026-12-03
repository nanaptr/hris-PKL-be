<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LoanMirror
{
    private static function date($v): ?string
    {
        if ($v === null || $v === '' || $v === '—') {
            return null;
        }
        try {
            if (is_numeric($v) && (float) $v > 1e11) {
                return Carbon::createFromTimestampMs((int) $v)->toDateString();
            }

            return AttendanceMirror::parseDate((string) $v)?->toDateString() ?? Carbon::parse((string) $v)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function review($v): string
    {
        $v = strtolower(trim((string) $v));

        return in_array($v, ['approved', 'rejected', 'pending'], true) ? $v : 'pending';
    }

    private static function num($v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    public static function sync(array $d): void
    {
        $rid = (string) ($d['id'] ?? '');
        $email = strtolower((string) ($d['email'] ?? ''));
        if ($rid === '' || $email === '') {
            return;
        }

        $user = DB::table('users')->whereRaw('lower(email) = ?', [$email])->first(['id']);
        $emp = $user ? DB::table('employees')->where('user_id', $user->id)->first(['name', 'join_date', 'position_id']) : null;
        if (!$user || !$emp) {
            return;
        }

        $raw = strtolower((string) ($d['status'] ?? 'pending'));
        $approved = in_array($raw, ['active', 'approved', 'completed'], true);
        $status = $approved ? 'approved' : (in_array($raw, ['rejected'], true) ? 'rejected' : (in_array($raw, ['cancelled', 'canceled'], true) ? 'rejected' : 'pending'));
        // Tabel loans (cermin) hanya mengenal pending|approved|rejected: pinjaman yang dibatalkan dicatat 'rejected'
        $amount = self::num($d['amount'] ?? 0);
        $tenor = max((int) ($d['tenor'] ?? 0), 0);
        $monthly = self::num($d['monthly'] ?? 0);
        $remaining = $approved ? self::num($d['remaining'] ?? $amount) : 0;
        $history = array_values(array_filter($d['paymentHistory'] ?? [], fn ($p) => is_array($p) && self::num($p['amount'] ?? 0) > 0));

        $row = [
            'user_id' => $user->id,
            'title' => (string) ($d['purpose'] ?? 'Pinjaman'),
            'reason' => (string) ($d['reason'] ?? ''),
            'employee_name' => $emp->name,
            'join_date' => $emp->join_date,
            'position' => DB::table('positions')->where('id', $emp->position_id)->value('name') ?: '-',
            'submission_date' => self::date($d['createdAt'] ?? null) ?? self::date($d['submittedAt'] ?? null) ?? now()->toDateString(),
            'loan_type' => 'Pinjaman Karyawan',
            'amount' => $amount,
            'tenor' => $tenor,
            'disbursement_date' => self::date($d['disbursedAt'] ?? null),
            'status' => $status,
            'rejection_reason' => ($d['rejectionReason'] ?? null) ?: null,
            'approved_amount' => $approved ? $amount : 0,
            'approved_installment' => $approved ? $monthly : 0,
            'current_installment' => $approved ? self::num($d['nextInstallment'] ?? 0) : 0,
            'remaining_balance' => $remaining,
            'hr_approval' => self::review($d['hrReview'] ?? null),
            'finance_approval' => self::review($d['financeReview'] ?? null),
            'settled_at' => $raw === 'completed' ? now() : null,
            'updated_at' => now(),
        ];

        DB::transaction(function () use ($rid, $row, $approved, $tenor, $monthly, $amount, $history, $d) {
            $existing = DB::table('loans')->where('record_id', $rid)->first(['id', 'created_at', 'settled_at']);
            if ($existing) {
                if ($existing->settled_at && $row['settled_at']) {
                    $row['settled_at'] = $existing->settled_at;
                }
                DB::table('loans')->where('id', $existing->id)->update($row);
                $loanId = $existing->id;
            } else {
                $loanId = DB::table('loans')->insertGetId($row + [
                    'record_id' => $rid,
                    'notes' => null,
                    'other_deductions' => 0,
                    'cco_approval' => 'pending',
                    'ceo_approval' => 'pending',
                    'created_at' => now(),
                ]);
            }

            // Cicilan dibangun ulang dari riwayat pembayaran (lunas) + sisa jadwal (belum dibayar)
            DB::table('loan_installments')->where('loan_id', $loanId)->delete();
            if (!$approved || $tenor < 1) {
                return;
            }

            $seq = 0;
            $paidSum = 0.0;
            foreach ($history as $p) {
                $seq++;
                $paidSum += self::num($p['amount']);
                $dt = self::date($p['date'] ?? null) ?? now()->toDateString();
                DB::table('loan_installments')->insert([
                    'loan_id' => $loanId, 'sequence' => $seq, 'due_date' => $dt, 'amount' => self::num($p['amount']),
                    'paid_at' => $dt, 'recorded_by' => null,
                    'notes' => trim(($p['method'] ?? '') . (empty($p['ref']) ? '' : ' · ' . $p['ref'])) ?: null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $left = max($amount - $paidSum, 0);
            $next = self::date($d['nextPayrollDate'] ?? null);
            $due = $next ? Carbon::parse($next) : Carbon::parse(self::date($d['disbursedAt'] ?? null) ?? now())->startOfMonth()->addMonthNoOverflow();
            while ($seq < $tenor && $left > 0) {
                $seq++;
                $pay = ($seq === $tenor || $monthly <= 0) ? $left : min($monthly, $left);
                DB::table('loan_installments')->insert([
                    'loan_id' => $loanId, 'sequence' => $seq, 'due_date' => $due->toDateString(), 'amount' => $pay,
                    'paid_at' => null, 'recorded_by' => null, 'notes' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $left -= $pay;
                $due = $due->copy()->addMonthNoOverflow();
            }
        });
    }

    public static function remove(array $d): void
    {
        if (!empty($d['id'])) {
            $loan = DB::table('loans')->where('record_id', (string) $d['id'])->first(['id']);
            if ($loan) {
                DB::table('loan_installments')->where('loan_id', $loan->id)->delete();
                DB::table('loans')->where('id', $loan->id)->delete();
            }
        }
    }

    public static function syncAll(): int
    {
        $n = 0;
        foreach (DB::table('records')->where('collection', 'loans')->get() as $r) {
            self::sync(json_decode($r->data, true) ?: []);
            $n++;
        }

        return $n;
    }
}
