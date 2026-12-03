<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AppSettingSeeder extends Seeder
{
    // Sesuai tabel app_settings di database saat ini
    public function settings(): array
    {
        return [
            'allowLeaveCarryOver' => false,
            'allowOutsideRadius' => true,
            'autoPayrollDeduction' => true,
            'companyName' => 'PT Sinergi Digital Teknologi',
            'deductCollectiveLeave' => true,
            'defaultLeaveQuota' => 14,
            'earlyClockOutRule' => 'Require reason',
            'lateWarningLimit' => 3,
            'leaveNoticeDays' => 5,
            'loanWorkflow' => '2-Stage (HR -> Finance)',
            'maxLeavePerRequest' => 3,
            'maxLoanMultiplier' => 1,
            'maxLoanTenor' => 12,
            'minLoanAmount' => 1000000,
            'officeAddress' => 'Kebayoran Square Business Park, Jl. Boulevard Bintaro Jaya No.C03, Pd. Jaya, Kec. Pd. Aren, Kota Tangerang Selatan, Banten 15222',
            'officeLat' => -6.272654,
            'officeLng' => 106.712785,
            'outsideRadiusRule' => 'Require reason',
            'payrollDay' => 25,
            'prorateByJoinDate' => true,
            'prorateDaysPerMonth' => 1,
            'prorateEndMonth' => 11,
            'rbacModules' => [
                'modules' => [
                    'Admin' => ['dashboard', 'users-roles', 'reports', 'system-settings'],
                    'HR' => ['dashboard', 'attendance', 'leave', 'loans', 'employees', 'reports'],
                    'Finance' => ['dashboard', 'attendance', 'leave', 'loans', 'reports'],
                    'PM' => ['dashboard', 'attendance', 'leave', 'loans'],
                    'Manager' => ['dashboard', 'attendance', 'leave', 'loans'],
                    'Employee' => ['dashboard', 'attendance', 'leave', 'loans'],
                ],
                'updatedBy' => 'system.admin@lenna.ai',
            ],
            'requireLeaveApproval' => true,
            'requireSelfiePhoto' => true,
            'workEndTime' => '17:30',
            'workRadius' => 50,
            'workStartTime' => '08:30',
            'workingDuration' => 9,
        ];
    }

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach ($this->settings() as $key => $value) {
            $rows[] = [
                'key' => $key,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Hanya kunci yang belum ada; nilai yang sudah diubah Admin tidak ditimpa
        DB::table('app_settings')->insertOrIgnore($rows);
    }
}
