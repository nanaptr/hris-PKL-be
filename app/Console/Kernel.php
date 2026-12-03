<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
        // $schedule->command('attendance:update-missing-checkouts')->daily();
        // Daftar tugas dan jadwalnya ada di App\Support\ScheduledJobs
        foreach (\App\Support\ScheduledJobs::all() as $key => [$command, $cron]) {
            $schedule->command($command)->cron($cron)->timezone(config('hris.timezone'))
                ->onSuccess(fn () => \App\Support\ScheduledJobs::markRan($key));
        }
        // Jalankan tugas yang terlewat saat server mati
        $schedule->command('schedule:catch-up')->everyFiveMinutes()->withoutOverlapping(30);
        // $schedule->command('payroll:generate')->dailyAt('00:30')->timezone(config('hris.timezone'));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
