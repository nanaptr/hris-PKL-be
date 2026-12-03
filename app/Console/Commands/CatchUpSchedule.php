<?php

namespace App\Console\Commands;

use App\Support\ScheduledJobs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

// Susulkan tugas terjadwal yang terlewat (komputer tidur/mati/scheduler belum jalan saat jamnya)
class CatchUpSchedule extends Command
{
    protected $signature = 'schedule:catch-up {--dry-run : Hanya tampilkan tugas yang akan disusulkan}';
    protected $description = 'Jalankan tugas terjadwal yang terlewat karena komputer tidur atau mati';

    public function handle(): int
    {
        $now = now();
        $ran = 0;
        foreach (ScheduledJobs::all() as $key => [$command, $cron, $catchUp]) {
            $last = ScheduledJobs::lastRun($key);
            $due = ScheduledJobs::previousDue($cron, $now);
            if (!ScheduledJobs::needsCatchUp($key, $cron, $last, $now)) {
                // Pertama kali dipasang: catat jadwal terakhir sebagai acuan supaya tidak disusulkan mundur jauh
                if ($last === null && !$this->option('dry-run') && $now->gte($due->copy()->addMinutes(ScheduledJobs::GRACE_MINUTES))) {
                    ScheduledJobs::markRan($key, $due);
                }
                continue;
            }
            $this->line("Susulan {$key}: jadwal {$due->toDateTimeString()} " . ($last ? "(terakhir jalan {$last->toDateTimeString()})" : '(belum ada catatan)'));
            if ($this->option('dry-run')) {
                continue;
            }
            try {
                $code = Artisan::call($catchUp);
                $out = trim(Artisan::output());
                if ($code === 0) {
                    ScheduledJobs::markRan($key);
                    $ran++;
                    Log::info("schedule:catch-up {$key} ({$catchUp}) untuk jadwal {$due->toDateTimeString()}: {$out}");
                } else {
                    Log::warning("schedule:catch-up {$key} gagal (kode {$code}): {$out}");
                }
            } catch (\Throwable $e) {
                Log::error("schedule:catch-up {$key} gagal: " . $e->getMessage());
            }
        }
        $this->info("Tugas disusulkan: {$ran}");
        return self::SUCCESS;
    }
}
