<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

// Data SINTETIS untuk development/testing
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $password = env('SEED_DEMO_PASSWORD', 'password');

        // position_id / division_id mengacu ke EmployeeSeeder
        $people = [
            ['Demo Staff A', 'staff.a@example.test', 4, 1, '3201000000000001'],
            ['Demo Staff B', 'staff.b@example.test', 4, 1, '3201000000000002'],
            ['Demo Product Manager', 'pm@example.test', 1, 1, '3201000000000003'],
            ['Demo Finance', 'finance@example.test', 9, 6, '3201000000000004'],
            ['Demo CEO', 'ceo@example.test', 6, 7, '3201000000000005'],
        ];

        foreach ($people as [$name, $email, $position, $division, $nik]) {
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = User::create(['email' => $email, 'password' => Hash::make($password)]);
            $employee = Employee::create([
                'name' => $name,
                'nik' => $nik,
                'join_date' => '2024-01-01',
                'position_id' => $position,
                'division_id' => $division,
                'user_id' => $user->id,
                'gender' => 'other',
                'sisa_cuti' => config('hris.leave.annual_quota'),
            ]);
            $user->update(['employee_id' => $employee->id]);
        }
    }
}
