<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Carbon;

class PruneExpiredTokens extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'auth:prune-expired-tokens';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Prune expired personal access tokens from the database';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Pruning expired tokens...');
        
        $totalDeleted = PersonalAccessToken::where('expires_at', '<', now())->delete();
        
        $this->info("Successfully deleted {$totalDeleted} expired tokens.");
        
        return Command::SUCCESS;
    }
}