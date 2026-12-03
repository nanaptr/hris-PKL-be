<?php
// Example event class in Laravel backend
namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AttendanceCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $attendance;

    public function __construct($attendance)
    {
        // Make sure employee relation is loaded
        if (!$attendance->relationLoaded('employee')) {
            $attendance->load('employee', 'employee.division', 'employee.position');
        }
        
        $this->attendance = $attendance;
    }

    public function broadcastOn()
    {
        return new Channel('attendance');
    }

    public function broadcastAs()
    {
        return 'attendance-created';
    }
}