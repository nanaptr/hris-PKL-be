<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Akun awal untuk login pertama kali: System Admin dan Admin HR.
 *
 * Password TIDAK disimpan di kode. Pakai SEED_ADMIN_PASSWORD di .env; kalau kosong,
 * dibuatkan password acak per akun dan ditampilkan sekali di console.
 * Akun yang emailnya sudah ada dilewati (password lama tidak diubah).
 */
class AdminUserSeeder extends Seeder
{
    public function accounts(): array
    {
        return [
            [
                'email' => 'system.admin@lenna.ai',
                'name' => 'System Admin',
                'nik' => 'EMP-001',
                'join_date' => '2023-01-01',
                'division_id' => 7,  // Administration
                'position_id' => 11, // Admin -> role admin
            ],
            [
                'email' => 'admin@lenna.ai',
                'name' => 'Admin HR',
                'nik' => 'EMP-009',
                'join_date' => '2023-01-01',
                'division_id' => 8, // HR
                'position_id' => 8, // HR -> role hr
            ],
        ];
    }

    public function run(): void
    {
        foreach ($this->accounts() as $a) {
            if (DB::table('users')->where('email', $a['email'])->exists()) {
                $this->command?->line("Lewati {$a['email']}: sudah ada.");
                continue;
            }

            $password = env('SEED_ADMIN_PASSWORD') ?: Str::random(20);

            DB::transaction(function () use ($a, $password) {
                $now = now();

                $userId = DB::table('users')->insertGetId([
                    'email' => $a['email'],
                    'password' => Hash::make($password),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $employeeId = DB::table('employees')->insertGetId([
                    'nik' => $a['nik'],
                    'name' => $a['name'],
                    'join_date' => $a['join_date'],
                    'division_id' => $a['division_id'],
                    'position_id' => $a['position_id'],
                    'user_id' => $userId,
                    'sisa_cuti' => config('hris.leave.annual_quota', 12),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('users')->where('id', $userId)->update(['employee_id' => $employeeId]);
            });

            if (!env('SEED_ADMIN_PASSWORD')) {
                $this->command?->warn("Password awal {$a['email']}: {$password} (simpan sekarang, tidak ditampilkan lagi)");
            }
        }
    }
}
