<?php

namespace App\Console\Commands;

use App\Support\CutiMirror;
use Illuminate\Console\Command;

class SyncCutiMirror extends Command
{
    protected $signature = 'cuti:sync-mirror {--prune : Hapus juga salinan yang catatan aslinya sudah tidak ada di records}';

    protected $description = 'Salin pengajuan cuti di records ke tabel cuti';

    public function handle(): int
    {
        $this->info('Cuti disalin ke tabel cuti: ' . CutiMirror::syncAll() . ' catatan');
        if ($this->option('prune')) {
            $ids = \Illuminate\Support\Facades\DB::table('records')->where('collection', 'leaves')->pluck('id');
            $n = \Illuminate\Support\Facades\DB::table('cuti')->whereNotNull('record_id')->whereNotIn('record_id', $ids)->delete();
            $this->info('Salinan yatim dihapus: ' . $n);
        }

        return self::SUCCESS;
    }
}
