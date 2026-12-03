<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LemburanDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $lemburanId;
    public $employeeId;

    public function __construct($lemburanId, $employeeId)
    {
        $this->lemburanId = $lemburanId;
        $this->employeeId = $employeeId;
    }

    public function broadcastOn()
    {
        return new Channel('lemburan');
    }

    public function broadcastAs()
    {
        return 'lemburan-deleted';
    }
}