<?php

namespace App\Repositories;

use App\Models\Lemburan;
use App\Models\LemburanMaster;

class LemburRepository
{
    public function all($startDate = null, $endDate = null)
    {
        $query = Lemburan::with('employee')
            ->orderBy('tgl_lembur', 'desc')
            ->orderBy('created_at', 'desc');
        
        if ($startDate && $endDate) {
            $query->whereBetween('tgl_lembur', [$startDate, $endDate]);
        }
        
        return $query->paginate(10);
    }

    public function findByKaryawan($id, $startDate = null, $endDate = null)
    {
        $query = Lemburan::with('employee')
            ->where('employee_id', $id)
            ->orderBy('tgl_lembur', 'desc');

        if ($startDate && $endDate) {
            $query->whereBetween('tgl_lembur', [$startDate, $endDate]);
        }

        return $query->paginate(10);
    }

    public function getAllByKaryawan($id, $startDate = null, $endDate = null, $status = null)
    {
        $query = Lemburan::with('employee')
            ->where('employee_id', $id)
            ->orderBy('created_at', 'desc')
            ->orderBy('tgl_lembur', 'desc');
            
        if ($startDate && $endDate) {
            $query->whereBetween('tgl_lembur', [$startDate, $endDate]);
        }

        if ($status) {
            $query->where('status', $status);
        }
        
        return $query->get();
    }

    public function findById($id)
    {
        return Lemburan::with('employee')->find($id);
    }


    public function create(array $data)
    {
        $data['total_duration'] = (int) $data['total_duration'];

        $lemburan = Lemburan::create($data);

        $employeeId = $data['employee_id'];
        $lemburanMaster = LemburanMaster::where('employee_id', $employeeId)->first();

        if (!$lemburanMaster) {
            LemburanMaster::create([
                'employee_id' => $employeeId,
                'lemburan_id' => [$lemburan->id],
                'total_lemburan' => 0
            ]);
        } else {
            // Just add the lemburan ID to the list but don't update total_lemburan
            $currentIds = $lemburanMaster->lemburan_id ?? [];
            if (!in_array($lemburan->id, $currentIds)) {
                $currentIds[] = $lemburan->id;
                $lemburanMaster->update(['lemburan_id' => $currentIds]);
            }
        }

        event(new \App\Events\LemburanCreated($lemburan));

        return [
            'lemburan' => $lemburan,
        ];
    }

    public function update(Lemburan $lemburan, array $data)
    {
        $previousDuration = $lemburan->total_duration;
        $previousStatus = $lemburan->status;
        
        $data['total_duration'] = (int) $data['total_duration'];
        
        $lemburan->update($data);
        
        // Only update total_lemburan if status was already approved
        if ($previousStatus === 'approved') {
            $lemburanMaster = LemburanMaster::where('employee_id', $lemburan->employee_id)->first();
            
            if ($lemburanMaster) {
                // Calculate the difference in duration
                $durationDifference = (int)$data['total_duration'] - (int)$previousDuration;
                
                if ($durationDifference != 0) {
                    $newTotal = max(0, (int)$lemburanMaster->total_lemburan + $durationDifference);
                    $lemburanMaster->update(['total_lemburan' => $newTotal]);
                }
            }
        }
        
        event(new \App\Events\LemburanUpdated($lemburan));
        
        return [
            'lemburan' => $lemburan,
        ];
    }

    public function delete(Lemburan $lemburan)
    {
        $employeeId = $lemburan->employee_id;
        $lemburanId = $lemburan->id;
        $durationToRemove = $lemburan->total_duration;

        $lemburanMaster = LemburanMaster::where('employee_id', $employeeId)->first();
        if ($lemburanMaster) {
            $currentIds = $lemburanMaster->lemburan_id ?? [];
            $currentIds = array_filter($currentIds, function ($id) use ($lemburanId) {
                return $id != $lemburanId;
            });

            // Only update total if lemburan status is approved
            if ($lemburan->status === 'approved') {
                $newTotal = max(0, (int)$lemburanMaster->total_lemburan - (int)$durationToRemove);
                
                $lemburanMaster->update([
                    'lemburan_id' => $currentIds,
                    'total_lemburan' => $newTotal
                ]);
            } else {
                // If not approved, only update the lemburan_id array
                $lemburanMaster->update([
                    'lemburan_id' => $currentIds
                ]);
            }
        }

        event(new \App\Events\LemburanDeleted($lemburanId, $employeeId));

        return $lemburan->delete();
    }

    public function updateStatus(Lemburan $lemburan, $status)
    {
        $previousStatus = $lemburan->status;
        
        if ($status == 'rejected') {
            $lemburan->update([
                'status' => $status,
                'alasan_penolakan' => request()->alasan_penolakan
            ]);
            
            // If was previously approved, subtract the duration from total
            if ($previousStatus === 'approved') {
                $lemburanMaster = LemburanMaster::where('employee_id', $lemburan->employee_id)->first();
                
                if ($lemburanMaster) {
                    $newTotal = max(0, (int)$lemburanMaster->total_lemburan - (int)$lemburan->total_duration);
                    $lemburanMaster->update(['total_lemburan' => $newTotal]);
                }
            }
        } else {
            $lemburan->update(['status' => $status]);

            // Only add to total_lemburan if status changed from non-approved to approved
            if ($status === 'approved' && $previousStatus !== 'approved') {
                $lemburanMaster = LemburanMaster::where('employee_id', $lemburan->employee_id)->first();
                
                if ($lemburanMaster) {
                    $currentIds = $lemburanMaster->lemburan_id ?? [];
                    
                    if (!in_array($lemburan->id, $currentIds)) {
                        $currentIds[] = $lemburan->id;
                        $lemburanMaster->update(['lemburan_id' => $currentIds]);
                    }
                    
                    $newTotal = (int)($lemburanMaster->total_lemburan) + (int)($lemburan->total_duration);
                    $lemburanMaster->update(['total_lemburan' => $newTotal]);
                }
            }
        }

        event(new \App\Events\LemburanStatusUpdated($lemburan));

        if ($lemburan->employee && $lemburan->employee->user_id) {
            $notificationService = app(\App\Services\NotificationService::class);

            if ($status === 'approved') {
                $notificationService->create(
                    $lemburan->employee->user_id,
                    'Permintaan Lembur Disetujui',
                    'Permintaan lembur Anda tanggal ' . $lemburan->tgl_lembur . ' telah disetujui.',
                    'lemburan',
                    ['id' => $lemburan->id, 'date' => $lemburan->tgl_lembur],
                    $lemburan
                );
            } elseif ($status === 'rejected') {
                $notificationService->create(
                    $lemburan->employee->user_id,
                    'Permintaan Lembur Ditolak',
                    'Permintaan lembur Anda tanggal ' . $lemburan->tgl_lembur . ' ditolak dengan alasan: ' . $lemburan->alasan_penolakan,
                    'lemburan',
                    [
                        'id' => $lemburan->id,
                        'date' => $lemburan->tgl_lembur,
                        'reason' => $lemburan->alasan_penolakan
                    ],
                    $lemburan
                );
            }
        }

        return $lemburan->fresh();
    }

    public function getLemburanMasterByEmployeeId($employeeId)
    {
        $lemburanMaster = LemburanMaster::where('employee_id', $employeeId)->first();

        if (!$lemburanMaster) {
            return null;
        }

        $lemburanIds = $lemburanMaster->lemburan_id ?? [];

        $lemburanIds = array_map('intval', $lemburanIds);

        return Lemburan::whereIn('id', $lemburanIds)->get();
    }

    public function getLemburanMasterByDivision($divisionId, $userId, $perPage = 10)
    {
        $employeeIds = \App\Models\Employee::where('division_id', $divisionId)->pluck('id')->toArray();

        return LemburanMaster::with('employee')
            ->whereIn('employee_id', $employeeIds)
            ->where('employee_id', '!=', $userId)
            ->orderBy('id', 'asc')
            ->paginate($perPage);
    }

    public function getAllLemburanMasters($perPage = 5)
    {
        return LemburanMaster::with('employee')
            ->orderBy('id', 'asc')
            ->paginate($perPage);
    }
}
