<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/** CUT-12: warning di bulan Desember bagi karyawan yang masih punya sisa cuti tahunan. */
class SendLeaveExpiryReminder extends Command
{
    protected $signature = 'cuti:december-reminder';
    protected $description = 'Kirim reminder sisa cuti tahunan yang akan hangus pada pergantian tahun';

    public function handle(NotificationService $notifications)
    {
        $count = 0;

        // Sisa dihitung dari data cuti yang sebenarnya (sama dengan angka di aplikasi), bukan dari kolom sisa_cuti
        Employee::whereNotNull('user_id')->chunkById(100, function ($employees) use ($notifications, &$count) {
            foreach ($employees as $employee) {
                $remaining = \App\Support\LeaveBalance::compute($employee)['remaining'];
                if ($remaining <= 0) {
                    continue;
                }
                $notifications->create(
                    $employee->user_id,
                    'Sisa Cuti Akan Hangus',
                    "Anda masih punya {$remaining} hari cuti tahunan. Sisa cuti tidak bisa dibawa ke tahun depan, gunakan sebelum 31 Desember.",
                    'cuti_reminder',
                    ['sisa_cuti' => $remaining]
                );
                $count++;
            }
        });

        $this->info("Reminder terkirim ke {$count} karyawan.");

        return Command::SUCCESS;
    }
}
