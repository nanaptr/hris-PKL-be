<?php

namespace App\Console\Commands;

use App\Support\AppSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Potong cicilan pinjaman otomatis pada tanggal gajian (pengaturan payrollDay)
class ProcessLoanPayroll extends Command
{
    protected $signature = 'loans:process-payroll {--date= : Tanggal acuan (YYYY-MM-DD), default hari ini}';
    protected $description = 'Potong cicilan pinjaman aktif yang sudah jatuh tempo gajian';

    private int $payDay;

    public function handle(): int
    {
        $settings = AppSettings::all();
        // Potong otomatis dimatikan: jadwal tetap disamakan dengan tanggal gajian terbaru, tetapi tidak ada yang dipotong
        $deductOn = !empty($settings['autoPayrollDeduction']);

        $this->payDay = min(max((int) $settings['payrollDay'], 1), 28);
        $today = Carbon::parse($this->option('date') ?: now(config('hris.timezone')))->startOfDay();
        $count = 0;

        $rows = DB::table('records')->where('collection', 'loans')->get();
        foreach ($rows as $row) {
            $loan = json_decode($row->data, true);
            if (($loan['status'] ?? null) !== 'ACTIVE') {
                continue;
            }

            $changed = false;
            // Jadwal selalu mengikuti tanggal gajian TERBARU di Pengaturan (dimajukan/dimundurkan pun tetap terpotong)
            $noHistory = empty($loan['paymentHistory']);
            $next = Carbon::parse($noHistory ? $this->firstPayrollDate($loan) : ($loan['nextPayrollDate'] ?? $this->firstPayrollDate($loan)))
                ->startOfDay()->day($this->payDay);
            if (($loan['nextPayrollDate'] ?? null) !== $next->toDateString()) {
                $loan['nextPayrollDate'] = $next->toDateString();
                $changed = true;
            }
            $guard = 0;

            while ($deductOn && ($loan['status'] ?? null) === 'ACTIVE' && $next->lte($today) && $guard++ < 36) {
                $ref = 'PAY-' . $next->format('Ym') . '-' . $loan['id'];
                $already = collect($loan['paymentHistory'] ?? [])->contains(fn ($p) => ($p['ref'] ?? null) === $ref);

                if (!$already) {
                    $this->deduct($loan, $next, $ref);
                    $count++;
                }
                $changed = true;
                $next = $next->copy()->addMonthNoOverflow()->day($this->payDay);
                if (($loan['status'] ?? null) === 'ACTIVE') {
                    $loan['nextPayrollDate'] = $next->toDateString();
                }
            }

            if ($changed) {
                DB::table('records')->where(['collection' => 'loans', 'id' => $row->id])->update([
                    'data' => json_encode($loan),
                    'updated_at' => now(),
                ]);
                \App\Support\LoanMirror::sync($loan);
            }
        }

        $this->info($deductOn ? "Pemotongan dicatat: {$count}" : 'Potong gaji otomatis dimatikan di Pengaturan; jadwal cicilan disesuaikan saja.');
        return self::SUCCESS;
    }

    // Cicilan pertama: tanggal gajian bulan SESUDAH bulan pencairan
    private function firstPayrollDate(array $loan): string
    {
        $base = !empty($loan['disbursedAt'])
            ? \App\Support\AttendanceMirror::parseDate($loan['disbursedAt'])
            : null;
        $base = $base ?: Carbon::now(config('hris.timezone'))->startOfDay();
        $first = $base->copy()->startOfMonth()->addMonthNoOverflow()->day($this->payDay);

        return $first->toDateString();
    }

    private function deduct(array &$loan, Carbon $due, string $ref): void
    {
        $remaining = (float) ($loan['remaining'] ?? 0);
        $monthly = (float) ($loan['monthly'] ?? 0) ?: (float) ($loan['nextInstallment'] ?? 0) ?: $remaining;
        $pay = min($monthly, $remaining);
        if ($pay <= 0) {
            return;
        }

        $loan['paid'] = (float) ($loan['paid'] ?? 0) + $pay;
        $loan['remaining'] = $remaining - $pay;
        $loan['paymentHistory'][] = [
            'date' => $due->toDateString(),
            'amount' => $pay,
            'method' => 'Potong Gaji (Payroll)',
            'ref' => $ref,
            'balanceBefore' => $remaining,
            'balanceAfter' => $loan['remaining'],
            'source' => 'auto-payroll',
            'by' => 'Sistem',
            'recordedAt' => (int) (microtime(true) * 1000),
        ];

        if ($loan['remaining'] <= 0) {
            $loan['remaining'] = 0;
            $loan['nextInstallment'] = '—';
            $loan['status'] = 'COMPLETED';
        } else {
            $loan['nextInstallment'] = min($monthly, $loan['remaining']);
        }
    }
}
