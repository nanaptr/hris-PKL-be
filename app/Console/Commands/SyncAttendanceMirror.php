<?php

namespace App\Console\Commands;

use App\Support\AttendanceMirror;
use Illuminate\Console\Command;

class SyncAttendanceMirror extends Command
{
    protected $signature = 'attendance:sync-mirror';

    protected $description = 'Salin catatan absen di records ke tabel attendances';

    public function handle(): int
    {
        $this->info('Absensi disalin ke tabel attendances: ' . AttendanceMirror::syncAll() . ' catatan');

        return self::SUCCESS;
    }
}
