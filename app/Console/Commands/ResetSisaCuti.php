<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\CutiService;
use Carbon\Carbon;

class ResetSisaCuti extends Command
{
    protected $signature = 'cuti:reset-cuti';
    protected $description = 'Command description';

    protected $cutiService;

    public function __construct(CutiService $cutiService)
    {
        parent::__construct();
        $this->cutiService = $cutiService;
    }

    public function handle()
    {
        $this->cutiService->resetCuti();

        $this->info('Sisa cuti berhasil direset');
        $this->info('Tanggal reset: ' . Carbon::now()->format('Y-m-d H:i:s'));

        return Command::SUCCESS;
    }
}
