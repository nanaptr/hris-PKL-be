<?php

namespace App\Events;

use App\Models\Asset;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssetUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $asset;

    public function __construct(Asset $asset)
    {
        $this->asset = $asset->load(['karyawan']);
    }

    public function broadcastOn()
    {
        return new Channel('assets');
    }

    public function broadcastAs()
    {
        return 'asset-updated';
    }
}