<?php

namespace App\Events;

use App\Models\Cuti;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CutiStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $cuti;

    public function __construct(Cuti $cuti)
    {
        $this->cuti = $cuti->load(['employee', 'approver', 'employee.position']);
    }

    public function broadcastOn()
    {
        return new Channel('cuti');
    }

    public function broadcastAs()
    {
        return 'cuti-status-updated';
    }
}