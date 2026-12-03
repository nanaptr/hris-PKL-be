<?php

namespace App\Console\Commands;

use App\Support\LeaveBalance;
use Illuminate\Console\Command;

/** Isi ulang kolom employees.sisa_cuti dari hasil hitungan sisa cuti (jaring pengaman harian; aman dijalankan berulang). */
class SyncLeaveBalances extends Command
{
    protected $signature = 'cuti:sync-balance';
    protected $description = 'Samakan kolom employees.sisa_cuti dengan sisa cuti hasil hitungan';

    public function handle(): int
    {
        $n = LeaveBalance::syncAll();
        $this->info("Sisa cuti disamakan untuk {$n} karyawan.");

        return self::SUCCESS;
    }
}
