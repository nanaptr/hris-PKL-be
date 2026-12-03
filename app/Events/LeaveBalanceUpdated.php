<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LeaveBalanceUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $change;

    public function __construct($change)
    {
        $this->change = $change;
    }

    public function broadcastOn()
    {
        return new Channel('employees');
    }

    public function broadcastAs()
    {
        return 'leave-balance-updated';
    }
}