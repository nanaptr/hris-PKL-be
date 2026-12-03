<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LoanDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $loanId;

    public function __construct($loanId)
    {
        $this->loanId = $loanId;
    }

    public function broadcastOn()
    {
        return new Channel('loan');
    }

    public function broadcastAs()
    {
        return 'loan-deleted';
    }
}