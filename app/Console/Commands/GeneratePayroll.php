<?php

namespace App\Console\Commands;

use App\Support\AppSettings;
use App\Support\PayrollService;
use Carbon\Carbon;
use Illuminate\Console\Command;

// Membuat (atau menghitung ulang) draft payroll bulan berjalan
class GeneratePayroll extends Command
{
    protected $signature = 'payroll:generate {--period= : Periode YYYY-MM, default bulan ini} {--force : Buat walau bukan tanggal gajian}';
    protected $description = 'Buat draft payroll bulanan semua karyawan bergaji';

    public function handle(): int
    {
        $now = Carbon::now(config('hris.timezone'));
        $period = $this->option('period') ?: $now->format('Y-m');
        $day = min(max((int) AppSettings::all()['payrollDay'], 1), 28);

        // Draft muncul beberapa hari sebelum tanggal gajian (pengaturan payrollDraftLeadDays) supaya HR sempat memeriksa
        $lead = min(max((int) (AppSettings::all()['payrollDraftLeadDays'] ?? 5), 0), 20);
        $startDay = max($day - $lead, 1);

        if (!$this->option('period') && !$this->option('force') && $now->day < $startDay) {
            $this->info("Belum waktunya: draft dibuat mulai tanggal {$startDay} (gajian tanggal {$day}).");
            return self::SUCCESS;
        }

        $p = \Illuminate\Support\Facades\DB::table('payrolls')->where('period', $period)->first();
        if ($p && $p->status !== 'draft') {
            $this->info("Payroll {$period} sudah {$p->status}; dilewati.");
            return self::SUCCESS;
        }

        PayrollService::generate($period);
        $this->info("Draft payroll {$period} dibuat/diperbarui.");
        return self::SUCCESS;
    }
}
