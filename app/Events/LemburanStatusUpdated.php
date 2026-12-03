<?php

namespace App\Events;

use App\Models\Lemburan;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LemburanStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $lemburan;

    public function __construct(Lemburan $lemburan)
    {
        $this->lemburan = $lemburan->load('employee');
    }

    public function broadcastOn()
    {
        return new Channel('lemburan');
    }

    public function broadcastAs()
    {
        return 'status-updated';
    }
}