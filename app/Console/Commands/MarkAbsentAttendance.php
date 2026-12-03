<?php

namespace App\Console\Commands;

use App\Support\AbsentMarker;
use Illuminate\Console\Command;

class MarkAbsentAttendance extends Command
{
    protected $signature = 'attendance:mark-absent {--today : Ikut mencatat hari ini (jadwal 23:59)}';

    protected $description = 'Hari kerja tanpa Clock In dan tanpa pengajuan cuti/sakit dicatat Alfa; Alfa yang tidak berlaku lagi dihapus';

    public function handle(): int
    {
        $r = AbsentMarker::reconcile(null, (bool) $this->option('today'));
        $this->info("Alfa dicatat {$r['created']}, dihapus {$r['removed']}");

        return self::SUCCESS;
    }
}
