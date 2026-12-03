<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class HandleNotCheckIn extends Command
{
    protected $signature = 'attendance:handle-not-check-in';
    protected $description = 'Command description';

    protected $attendanceService;

    public function __construct(AttendanceService $attendanceService)
    {
        parent::__construct();
        $this->attendanceService = $attendanceService;
    }

    public function handle()
    {
        $this->attendanceService->handleNotCheckIn();

        $this->info('Attendance records for employees who did not check in have been processed successfully.');
        $this->info('Please check the database for updated records.');

        return Command::SUCCESS;
    }
}
