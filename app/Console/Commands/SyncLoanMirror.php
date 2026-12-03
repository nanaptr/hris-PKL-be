<?php

namespace App\Console\Commands;

use App\Support\LoanMirror;
use Illuminate\Console\Command;

class SyncLoanMirror extends Command
{
    protected $signature = 'loans:sync-mirror {--prune : Hapus juga salinan yang catatan aslinya sudah tidak ada di records}';

    protected $description = 'Salin pinjaman di records ke tabel loans dan loan_installments';

    public function handle(): int
    {
        $this->info('Pinjaman disalin ke tabel loans: ' . LoanMirror::syncAll() . ' catatan');
        if ($this->option('prune')) {
            $ids = \Illuminate\Support\Facades\DB::table('records')->where('collection', 'loans')->pluck('id');
            $orphans = \Illuminate\Support\Facades\DB::table('loans')->whereNotNull('record_id')->whereNotIn('record_id', $ids)->pluck('id');
            \Illuminate\Support\Facades\DB::table('loan_installments')->whereIn('loan_id', $orphans)->delete();
            \Illuminate\Support\Facades\DB::table('loans')->whereIn('id', $orphans)->delete();
            $this->info('Salinan yatim dihapus: ' . count($orphans));
        }

        return self::SUCCESS;
    }
}
