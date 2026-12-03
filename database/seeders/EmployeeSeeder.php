<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use App\Models\Position;
use App\Models\Division;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        try {
            $positions = [
                ['id' => 1, 'name' => 'Product Manager'],
                ['id' => 2, 'name' => 'Project Manager'],
                ['id' => 3, 'name' => 'Head Operational'],
                ['id' => 4, 'name' => 'Staff'],
                ['id' => 5, 'name' => 'Head Marketing'],
                ['id' => 6, 'name' => 'CEO'],
                ['id' => 7, 'name' => 'CMO'],
                ['id' => 8, 'name' => 'HR'],
                ['id' => 9, 'name' => 'Finance'],
                ['id' => 10, 'name' => 'CCO'],
            ];

            foreach ($positions as $position) {
                Position::updateOrCreate(['id' => $position['id']], $position);
            }

            $divisions = [
                ['id' => 1, 'name' => 'Product'],
                ['id' => 2, 'name' => 'Project'],
                ['id' => 3, 'name' => 'Operational'],
                ['id' => 4, 'name' => 'Content Engineer'],
                ['id' => 5, 'name' => 'Sales'],
                ['id' => 6, 'name' => 'Finance'],
                ['id' => 7, 'name' => 'Administration'],
                ['id' => 8, 'name' => 'HR'],
            ];

            foreach ($divisions as $division) {
                Division::updateOrCreate(['id' => $division['id']], $division);
            }

            $employees = [
                [
                    'name' => 'Admin HR',
                    'email' => 'admin@lenna.ai',
                    'join_date' => '2023-01-01',
                    // Jangan commit password default. Set SEED_ADMIN_PASSWORD, atau dibuat acak dan ditampilkan sekali.
                    'password' => env('SEED_ADMIN_PASSWORD') ?: ($generated = \Illuminate\Support\Str::random(20)),
                    'position_id' => 8,  // HR
                    'division_id' => 8,   // HR
                    'nik' => '1001001001',
                    'birth_date' => '1990-01-15',
                    'address' => 'Jl. Merdeka No. 10, Jakarta',
                    'place_of_birth' => 'Jakarta',
                    'education' => 'S1 Human Resources Management',
                ],
            ];

            foreach ($employees as $employeeData) {
                if (User::where('email', $employeeData['email'])->exists()) {
                    Log::warning('Email sudah ada, skip: ' . $employeeData['email']);
                    continue;
                }

                if (isset($generated) && $this->command) {
                    $this->command->warn("Password awal {$employeeData['email']}: {$generated} (simpan sekarang, tidak ditampilkan lagi)");
                }

                $user = User::create([
                    'email' => $employeeData['email'],
                    'password' => Hash::make($employeeData['password']),
                ]);

                $employee = Employee::create([
                    'name' => $employeeData['name'] ?? null,
                    'nik' => $employeeData['nik'] ?? null,
                    'birth_date' => $employeeData['birth_date'] ?? null,
                    'position_id' => $employeeData['position_id'] ?? null,
                    'division_id' => $employeeData['division_id'] ?? null,
                    'address' => $employeeData['address'] ?? null,
                    'place_of_birth' => $employeeData['place_of_birth'] ?? null,
                    'education' => $employeeData['education'] ?? null,
                    'photo' => $employeeData['photo'] ?? null,
                    'join_date' => $employeeData['join_date'] ?? null,
                    'user_id' => $user->id,
                ]);

                $user->update(['employee_id' => $employee->id]);
            }
        } catch (\Exception $e) {
            Log::error('Gagal menjalankan EmployeeSeeder', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}