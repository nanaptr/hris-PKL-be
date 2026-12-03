<?php

namespace App\Console\Commands;

use App\Support\GoogleHolidays;
use Illuminate\Console\Command;

class SyncGoogleHolidays extends Command
{
    protected $signature = 'holidays:sync-google';
    protected $description = 'Tambahkan hari libur nasional dan cuti bersama terbaru dari Google Calendar';

    public function handle(): int
    {
        try {
            $r = GoogleHolidays::sync();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($r['added']) {
            \App\Support\LeaveBalance::syncAll();
        }
        $this->info("Google Calendar: {$r['fetched']} hari libur dibaca, {$r['added']} baru ditambahkan, {$r['skipped_excluded']} dilewati (sengaja dihapus).");

        return self::SUCCESS;
    }
}
