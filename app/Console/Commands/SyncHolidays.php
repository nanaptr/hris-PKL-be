<?php

namespace App\Console\Commands;

use App\Models\CollectiveLeave;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Isi/perbarui tabel holidays dari database/data/holidays.json (hasil sinkron Google Calendar "Hari libur di Indonesia"
class SyncHolidays extends Command
{
    protected $signature = 'holidays:sync {--file= : Jalur berkas JSON lain (default database/data/holidays.json)}';
    protected $description = 'Sinkronkan daftar libur nasional dan cuti bersama ke database';

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/holidays.json');
        $rows = json_decode(file_get_contents($path), true) ?: [];
        $new = 0;

        foreach ($rows as $r) {
            if (empty($r['date']) || empty($r['name'])) {
                continue;
            }
            $type = ($r['type'] ?? 'nasional') === 'cuti-bersama' ? 'cuti-bersama' : 'nasional';
            $exists = DB::table('holidays')->where('date', $r['date'])->exists();
            if (!$exists) {
                DB::table('holidays')->insert(['date' => $r['date'], 'name' => $r['name'], 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
                $new++;
            }
            if ($type === 'cuti-bersama') {
                CollectiveLeave::firstOrCreate(['date' => $r['date']], ['name' => $r['name']]);
            }
        }

        $this->info(count($rows) . " hari libur diperiksa, {$new} baru ditambahkan.");

        return self::SUCCESS;
    }
}
