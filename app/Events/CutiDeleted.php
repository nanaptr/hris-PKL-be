<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CutiDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $cutiId;
    public $employeeId;

    public function __construct($cutiId, $employeeId)
    {
        $this->cutiId = $cutiId;
        $this->employeeId = $employeeId;
    }

    public function broadcastOn()
    {
        return new Channel('cuti');
    }

    public function broadcastAs()
    {
        return 'cuti-deleted';
    }
}
