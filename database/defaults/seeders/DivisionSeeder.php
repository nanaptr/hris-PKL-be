<?php

namespace Database\Defaults\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DivisionSeeder extends Seeder
{
    use ResetsSequences;

    // Sesuai tabel divisions di database saat ini
    public const DIVISIONS = [
        1 => 'Product',
        2 => 'Project',
        3 => 'Operational',
        4 => 'Content Engineer',
        5 => 'Sales',
        6 => 'Finance',
        7 => 'Administration',
        8 => 'HR',
    ];

    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (self::DIVISIONS as $id => $name) {
            $rows[] = ['id' => $id, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
        }

        DB::table('divisions')->insertOrIgnore($rows);
        $this->resetSequence('divisions');
    }
}
