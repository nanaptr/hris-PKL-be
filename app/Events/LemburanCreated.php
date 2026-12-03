<?php

namespace App\Events;

use App\Models\Lemburan;
use App\Services\NotificationService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;

class LemburanCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $lemburan;

    public function __construct(Lemburan $lemburan)
    {
        $this->lemburan = $lemburan->load('employee');

        try {
            if ($this->lemburan->employee && $this->lemburan->employee->user_id) {
                $notificationService = App::make(NotificationService::class);

                $hrUsers = \App\Models\User::whereHas('employee', function ($q) {
                    $q->whereHas('position', function ($q2) {
                        $q2->where('name', 'HR');
                    });
                })->get();

                foreach ($hrUsers as $user) {
                    $notificationService->create(
                        $user->id,
                        'Permintaan Lembur Baru',
                        'Permintaan lembur baru dari ' . $this->lemburan->employee->name . ' menunggu persetujuan.',
                        'lemburan',
                        [
                            'id' => $this->lemburan->id,
                            'employee' => $this->lemburan->employee->name,
                            'date' => $this->lemburan->tgl_lembur
                        ],
                        $this->lemburan
                    );
                }

                $divisionId = $this->lemburan->employee->division_id;
                $samePositionUsers = \App\Models\User::whereHas('employee', function ($q) use ($divisionId) {
                    $q->where('division_id', $divisionId)
                        ->whereHas('position', function ($q2) {
                            $q2->whereRaw("LOWER(name) NOT IN ('staff', 'hr', 'ceo', 'cmo', 'cco', 'coo')");
                        });
                })->where('id', '!=', $this->lemburan->employee->user_id)
                    ->get();

                foreach ($samePositionUsers as $user) {
                    $notificationService->create(
                        $user->id,
                        'Permintaan Lembur Baru di Divisi Anda',
                        'Karyawan ' . $this->lemburan->employee->name . ' telah mengajukan lembur pada tanggal ' . $this->lemburan->tgl_lembur,
                        'lemburan',
                        [
                            'id' => $this->lemburan->id,
                            'employee' => $this->lemburan->employee->name,
                            'date' => $this->lemburan->tgl_lembur
                        ],
                        $this->lemburan
                    );
                }
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to create notification: ' . $e->getMessage());
        }
    }

    public function broadcastOn()
    {
        return new Channel('lemburan');
    }

    public function broadcastAs()
    {
        return 'lemburan-created';
    }
}
