<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

// Perhitungan payroll bulanan
class PayrollService
{
    public static function tz(): string
    {
        return config('hris.timezone', 'Asia/Jakarta');
    }

    // Buat draft payroll periode 'YYYY-MM', atau hitung ulang bila masih draft (koreksi HR dipertahankan)
    public static function generate(string $period, bool $reset = false): object
    {
        $start = Carbon::createFromFormat('Y-m-d', $period . '-01', self::tz())->startOfDay();
        $payroll = DB::table('payrolls')->where('period', $period)->first();
        if ($payroll && $payroll->status !== 'draft') {
            abort(422, 'Payroll periode ini sudah disetujui, tidak bisa dihitung ulang.');
        }

        // Potong cicilan yang sudah jatuh tempo dulu, supaya angkanya ikut terbaca (tidak tergantung urutan jadwal)
        try { \Illuminate\Support\Facades\Artisan::call('loans:process-payroll'); } catch (\Throwable $e) { \Log::warning('Proses cicilan gagal: ' . $e->getMessage()); }

        DB::transaction(function () use (&$payroll, $period, $start, $reset) {
            if (!$payroll) {
                $day = min(max((int) (AppSettings::all()['payrollDay'] ?? 25), 1), 28);
                $id = DB::table('payrolls')->insertGetId([
                    'period' => $period, 'status' => 'draft', 'pay_date' => $start->copy()->day($day)->toDateString(),
                    'generated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $payroll = DB::table('payrolls')->find($id);
            } else {
                // Draft ikut tanggal gajian terbaru dari pengaturan (kalau Admin mengubahnya setelah draft dibuat)
                $day = min(max((int) (AppSettings::all()['payrollDay'] ?? 25), 1), 28);
                DB::table('payrolls')->where('id', $payroll->id)->update([
                    'pay_date' => $start->copy()->day($day)->toDateString(), 'generated_at' => now(), 'updated_at' => now(),
                ]);
            }

            $salaries = DB::table('employee_salaries')->where('base_salary', '>', 0)->get()->keyBy('employee_id');
            $employees = DB::table('employees')->leftJoin('users', 'users.id', '=', 'employees.user_id')
                ->whereIn('employees.id', $salaries->keys())
                ->get(['employees.id', 'employees.join_date', 'employees.bank', 'employees.account_number', 'users.email']);

            foreach ($employees as $emp) {
                $old = DB::table('payroll_items')->where(['payroll_id' => $payroll->id, 'employee_id' => $emp->id])->first();
                $kept = $reset ? null : $old; // penyesuaian HR yang dipakai ulang
                $row = self::calculate($salaries[$emp->id], $emp, $start, [
                    'bonus' => (int) ($kept->bonus ?? 0),
                    'other_deduction' => (int) ($kept->other_deduction ?? 0),
                    'absent_days_override' => $kept->absent_days_override ?? null,
                ]);
                $row += ['note' => $kept->note ?? null, 'updated_at' => now()];
                if ($old) {
                    DB::table('payroll_items')->where('id', $old->id)->update($row);
                } else {
                    DB::table('payroll_items')->insert($row + ['payroll_id' => $payroll->id, 'employee_id' => $emp->id, 'created_at' => now()]);
                }
            }
        });

        return DB::table('payrolls')->where('period', $period)->first();
    }

    /** Hitung ulang satu baris payroll setelah HR mengubah bonus/potongan/alpa. */
    public static function recalcItem(int $itemId): void
    {
        $item = DB::table('payroll_items')->find($itemId);
        $payroll = DB::table('payrolls')->find($item->payroll_id);
        $salary = DB::table('employee_salaries')->where('employee_id', $item->employee_id)->first();
        $emp = DB::table('employees')->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->where('employees.id', $item->employee_id)
            ->first(['employees.id', 'employees.join_date', 'employees.bank', 'employees.account_number', 'users.email']);
        if (!$salary || !$emp) {
            return;
        }
        $start = Carbon::createFromFormat('Y-m-d', $payroll->period . '-01', self::tz())->startOfDay();
        $row = self::calculate($salary, $emp, $start, [
            'bonus' => (int) $item->bonus,
            'other_deduction' => (int) $item->other_deduction,
            'absent_days_override' => $item->absent_days_override,
        ]);
        DB::table('payroll_items')->where('id', $itemId)->update($row + ['updated_at' => now()]);
    }

    private static function calculate(object $salary, object $emp, Carbon $start, array $adj): array
    {
        $s = AppSettings::all();
        $base = (int) $salary->base_salary;
        $allowance = (int) $salary->fixed_allowance;
        $bonus = (int) $adj['bonus'];
        $gross = $base + $allowance + $bonus;

        $auto = self::absentDaysAuto($emp, $start);
        $absent = $adj['absent_days_override'] !== null ? (float) $adj['absent_days_override'] : $auto;
        $absentDeduction = !empty($s['payrollAbsentDeduction'])
            ? (int) round($base / max((int) $s['payrollWorkDays'], 1) * $absent)
            : 0;

        // Dasar iuran BPJS = gaji pokok + tunjangan tetap
        $wage = $base + $allowance;
        $kes = (int) floor(min($wage, (int) $s['payrollBpjsKesCap']) * (float) $s['payrollBpjsKesRate'] / 100);
        $jht = (int) floor($wage * (float) $s['payrollJhtRate'] / 100);
        $jp = (int) floor(min($wage, (int) $s['payrollJpCap']) * (float) $s['payrollJpRate'] / 100);

        $taxable = max($gross - $absentDeduction, 0);
        $rate = !empty($s['payrollPph21Enabled']) ? TerTable::rate($salary->ptkp_status, $taxable) : 0.0;
        $pph = (int) floor($taxable * $rate / 100);

        $loan = self::loanDeduction($emp->email, $start);
        $other = (int) $adj['other_deduction'];
        $net = $gross - $absentDeduction - $kes - $jht - $jp - $pph - $loan - $other;

        return [
            'base_salary' => $base, 'allowance' => $allowance, 'bonus' => $bonus, 'gross' => $gross,
            'absent_days' => $auto, 'absent_days_override' => $adj['absent_days_override'],
            'absent_deduction' => $absentDeduction,
            'bpjs_kesehatan' => $kes, 'bpjs_jht' => $jht, 'bpjs_jp' => $jp,
            'ptkp_status' => $salary->ptkp_status, 'ter_rate' => $rate, 'pph21' => $pph,
            'loan_deduction' => $loan, 'other_deduction' => $other, 'net' => $net,
            'bank' => $emp->bank, 'account_number' => $emp->account_number,
        ];
    }

    public static function absentDaysAuto(object $emp, Carbon $start): float
    {
        // Admin tidak memakai absensi (tidak punya menu Absensi), jadi tidak pernah dihitung alpa
        $position = strtolower((string) DB::table('employees')->join('positions', 'positions.id', '=', 'employees.position_id')
            ->where('employees.id', $emp->id)->value('positions.name'));
        if (in_array($position, config('hris.roles.admin', ['admin', 'it administrator']), true)) {
            return 0.0;
        }
        $start = $start->copy()->setTimezone(self::tz())->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $yesterday = Carbon::now(self::tz())->subDay()->startOfDay();
        if ($yesterday->lt($end)) {
            $end = $yesterday;
        }
        $from = $start->copy();
        // Tanggal masuk dibaca di zona waktu yang sama (WIB); kalau tidak, hari terakhir periode bisa terlewat
        $join = !empty($emp->join_date) ? Carbon::parse(substr((string) $emp->join_date, 0, 10), self::tz())->startOfDay() : null;
        if ($join && $join->gt($from)) {
            $from = $join;
        }
        if ($from->gt($end)) {
            return 0.0;
        }

        $holidays = DB::table('holidays')->whereBetween('date', [$from->toDateString(), $end->toDateString()])
            ->pluck('date')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip();

        // Aturan sama dengan catatan Alfa (AbsentMarker): hadir = ada Clock In (catatan Alfa tidak dihitung hadir);
        // bebas alpa = tertutup pengajuan cuti/sakit yang menunggu atau disetujui (ditolak/dibatalkan tetap alpa)
        $email = (string) $emp->email;
        $present = $email !== '' ? AbsentMarker::presentDays($email) + AbsentMarker::excusedDays($email) : [];

        $absent = 0;
        foreach (CarbonPeriod::create($from, $end) as $day) {
            $key = $day->toDateString();
            if ($day->isWeekend() || isset($holidays[$key]) || isset($present[$key])) {
                continue;
            }
            $absent++;
        }

        return (float) $absent;
    }

    /** Total cicilan pinjaman yang tercatat terpotong pada bulan periode (dari paymentHistory). */
    private static function loanDeduction(?string $email, Carbon $start): int
    {
        if (!$email) {
            return 0;
        }
        $month = $start->format('Y-m');
        $total = 0;
        foreach (DB::table('records')->where('collection', 'loans')->whereRaw('lower(owner_email) = ?', [strtolower($email)])->pluck('data') as $json) {
            $loan = json_decode($json, true) ?: [];
            foreach ($loan['paymentHistory'] ?? [] as $p) {
                // Hanya cicilan yang dipotong dari gaji; pelunasan/cicilan yang ditransfer sendiri (payoff, manual) bukan potongan gaji
                if (in_array($p['source'] ?? '', ['payoff', 'manual'], true)) {
                    continue;
                }
                if (str_starts_with((string) ($p['date'] ?? ''), $month)) {
                    $total += (int) round((float) ($p['amount'] ?? 0));
                }
            }
            // Draft dibuat sebelum tanggal gajian: cicilan bulan ini belum tercatat, jadi dibaca dari jadwalnya
            if (($loan['status'] ?? null) === 'ACTIVE' && str_starts_with((string) ($loan['nextPayrollDate'] ?? ''), $month)) {
                $remaining = (float) ($loan['remaining'] ?? 0);
                $monthly = (float) ($loan['monthly'] ?? 0) ?: (float) ($loan['nextInstallment'] ?? 0) ?: $remaining;
                $total += (int) round(min($monthly, $remaining));
            }
        }

        return $total;
    }

    public static function syncSalaryRecord(string $email, int $base): void
    {
        $email = strtolower($email);
        DB::table('records')->updateOrInsert(
            ['collection' => 'salaries', 'id' => $email],
            [
                'owner_email' => $email,
                'data' => json_encode(['id' => $email, 'email' => $email, 'salary' => $base]),
                'updated_at' => now(), 'created_at' => now(),
            ]
        );
    }

    // Kebalikannya: gaji dari records disalin ke employee_salaries sebagai gaji pokok
    public static function salaryFromRecord(array $data): void
    {
        $email = strtolower((string) ($data['email'] ?? ''));
        $base = (int) round((float) ($data['salary'] ?? 0));
        $empId = $email ? DB::table('employees')->join('users', 'users.id', '=', 'employees.user_id')
            ->whereRaw('lower(users.email) = ?', [$email])->value('employees.id') : null;
        if (!$empId) {
            return;
        }
        $row = DB::table('employee_salaries')->where('employee_id', $empId)->first();
        if ($row) {
            DB::table('employee_salaries')->where('id', $row->id)->update(['base_salary' => $base, 'updated_at' => now()]);
        } else {
            DB::table('employee_salaries')->insert(['employee_id' => $empId, 'base_salary' => $base, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Kirim email slip gaji ke karyawan untuk baris yang baru dibayar. Gagal kirim tidak membatalkan pembayaran. */
    public static function emailPaid(array $itemIds): int
    {
        $sent = 0;
        $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $rows = DB::table('payroll_items as i')
            ->join('payrolls as p', 'p.id', '=', 'i.payroll_id')
            ->join('employees as e', 'e.id', '=', 'i.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('positions as ps', 'ps.id', '=', 'e.position_id')
            ->leftJoin('divisions as dv', 'dv.id', '=', 'e.division_id')
            ->whereIn('i.id', $itemIds)->whereNull('i.emailed_at')
            ->get(['i.*', 'p.period', 'e.name', 'u.email', 'ps.name as position', 'dv.name as division']);

        foreach ($rows as $r) {
            if (!$r->email) {
                continue;
            }
            try {
                $slip = (array) $r;
                [$y, $m] = explode('-', $r->period);
                $slip['period_label'] = $bulan[(int) $m - 1] . ' ' . $y;
                \Illuminate\Support\Facades\Mail::to($r->email)->send(new \App\Mail\PayslipMail($slip));
                DB::table('payroll_items')->where('id', $r->id)->update(['emailed_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                \Log::warning("Email slip gaji gagal ({$r->email}): " . $e->getMessage());
            }
        }

        return $sent;
    }

    /** Status payroll menjadi 'paid' bila semua baris sudah dibayar. */
    public static function refreshPaidStatus(int $payrollId, ?int $by = null): void
    {
        $left = DB::table('payroll_items')->where('payroll_id', $payrollId)->whereNull('paid_at')->count();
        if ($left === 0 && DB::table('payroll_items')->where('payroll_id', $payrollId)->exists()) {
            DB::table('payrolls')->where('id', $payrollId)->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $by, 'updated_at' => now()]);
        }
    }
}
