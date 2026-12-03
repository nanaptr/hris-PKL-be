<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssetDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $assetId;

    public function __construct($assetId)
    {
        $this->assetId = $assetId;
    }

    public function broadcastOn()
    {
        return new Channel('assets');
    }

    public function broadcastAs()
    {
        return 'asset-deleted';
    }
}