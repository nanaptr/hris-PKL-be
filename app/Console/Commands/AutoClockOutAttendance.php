<?php

namespace App\Console\Commands;

use App\Support\ForgotClockOut;
use Illuminate\Console\Command;

class AutoClockOutAttendance extends Command
{
    protected $signature = 'attendance:auto-clockout {--today : Ikut menutup catatan hari ini yang masih terbuka (jadwal 23:59)}';

    protected $description = 'Catatan absen hari sebelumnya yang belum Clock Out ditutup dengan jam pulang (durasi tetap dihitung) dan ditandai lupa Clock Out';

    public function handle(): int
    {
        $n = ForgotClockOut::run(null, (bool) $this->option('today'));
        $this->info("Lupa Clock Out ditutup sampai jam pulang untuk $n catatan");

        return self::SUCCESS;
    }
}
