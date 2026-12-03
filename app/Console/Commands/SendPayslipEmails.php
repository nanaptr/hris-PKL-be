<?php

namespace App\Console\Commands;

use App\Support\PayrollService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Kirim ulang email slip gaji yang belum terkirim (mis. SMTP sempat mati)
class SendPayslipEmails extends Command
{
    protected $signature = 'payroll:send-emails {--period= : Periode YYYY-MM, default semua yang sudah dibayar}';
    protected $description = 'Kirim email slip gaji untuk payroll yang sudah dibayar tetapi emailnya belum terkirim';

    public function handle(): int
    {
        $q = DB::table('payroll_items as i')->join('payrolls as p', 'p.id', '=', 'i.payroll_id')
            ->whereNotNull('i.paid_at')->whereNull('i.emailed_at');
        if ($this->option('period')) {
            $q->where('p.period', $this->option('period'));
        }
        $ids = $q->pluck('i.id')->all();
        $this->info('Terkirim: ' . PayrollService::emailPaid($ids) . ' dari ' . count($ids));

        return self::SUCCESS;
    }
}
