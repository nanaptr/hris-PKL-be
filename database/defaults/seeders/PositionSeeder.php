<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PositionSeeder extends Seeder
{
    use ResetsSequences;

    // Sesuai tabel positions di database saat ini (id dipertahankan, termasuk yang loncat).
    // Role aplikasi ditentukan dari nama posisi, lihat config/hris.php -> roles.
    public const POSITIONS = [
        1 => 'Product Manager',
        2 => 'Project Manager',
        3 => 'Head Operational',
        4 => 'Staff',
        5 => 'Head Marketing',
        8 => 'HR',
        9 => 'Finance',
        11 => 'Admin',
    ];

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (self::POSITIONS as $id => $name) {
            $rows[] = ['id' => $id, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
        }

        DB::table('positions')->insertOrIgnore($rows);
        $this->resetSequence('positions');
    }
}
