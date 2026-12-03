<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ContractDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $contractId;
    public $employeeId;

    public function __construct($contractId, $employeeId = null)
    {
        $this->contractId = $contractId;
        $this->employeeId = $employeeId;
    }

    public function broadcastOn()
    {
        return new Channel('contract');
    }

    public function broadcastAs()
    {
        return 'contract-deleted';
    }
}