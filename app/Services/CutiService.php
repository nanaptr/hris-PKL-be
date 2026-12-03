<?php

namespace App\Services;

use App\Models\Cuti;
use App\Models\Attendance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use App\Models\CutiMaster;
use App\Models\Employee;

class CutiService
{
    public function getAllCuti($status)
    {
        $query = Cuti::with(['employee', 'employee.position'])->visibleTo(auth()->user())->orderBy('id', 'DESC');

        if ($status) {
            $query->where('type', $status);
        }

        $cutiList = $query->paginate(10);

        return [
            'data' => $cutiList->items(),
            'total' => $cutiList->total(),
            'per_page' => $cutiList->perPage(),
            'current_page' => $cutiList->currentPage(),
            'last_page' => $cutiList->lastPage(),
        ];
    }

    public function getByDivision($divisionId, $userId, $status)
    {
        $userEmployee = \App\Models\Employee::where('user_id', $userId)->first();

        if (!$userEmployee || $userEmployee->division_id != $divisionId) {
            return [
                'data' => [],
                'total' => 0,
                'per_page' => 10,
                'current_page' => 1,
                'last_page' => 1,
            ];
        }

        // Get all employees in the same division except the current user
        $employeeIds = \App\Models\Employee::where('division_id', $divisionId)
            ->where('id', '!=', $userEmployee->id)
            ->pluck('id')
            ->toArray();

        $query = Cuti::with(['employee', 'employee.position'])
            ->whereIn('id_karyawan', $employeeIds)
            ->orderBy('id', 'DESC');

        if ($status) {
            $query->where('type', $status);
        }

        $cutiList = $query->paginate(10);

        return [
            'data' => $cutiList->items(),
            'total' => $cutiList->total(),
            'per_page' => $cutiList->perPage(),
            'current_page' => $cutiList->currentPage(),
            'last_page' => $cutiList->lastPage(),
        ];
    }

    public function getById($status)
    {
        $query = Cuti::with(['employee', 'approver'])->orderBy('tanggal_mulai_cuti', 'DESC')->where('id_karyawan', auth()->user()->employee->id);

        if ($status) {
            $query->where('type', $status);
        }

        $cutiList = $query->paginate(10);

        return [
            'data' => $cutiList->items(),
            'total' => $cutiList->total(),
            'per_page' => $cutiList->perPage(),
            'current_page' => $cutiList->currentPage(),
            'last_page' => $cutiList->lastPage(),
        ];
    }

    public function getAllCutiForAdmin($perPage = 10, $page = 1, $status = null)
    {
        $query = Cuti::with(['employee', 'employee.position', 'employee.division'])
            ->visibleTo(auth()->user())
            ->orderBy('created_at', 'DESC');

        if ($status) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    public function getCutiStats()
    {
        $user = auth()->user();
        $base = fn () => Cuti::visibleTo($user)->where('id_karyawan', '!=', $user->employee->id);

        return [
            'pending' => $base()->where('status', 'pending')->count(),
            'approved' => $base()->where('status', 'approved')->count(),
            'rejected' => $base()->where('status', 'rejected')->count(),
            'awaiting_my_action' => app(LeaveService::class)->awaitingActor($user)->count(),
        ];
    }

    public function getCutiById($id)
    {
        return Cuti::findOrFail($id);
    }

    public function resetCuti()
    {
        // CUT-11: sisa cuti tahunan hangus (tidak carry-over) saat berganti tahun
        Employee::query()->chunkById(100, function ($employees) {
            foreach ($employees as $employee) {
                $employee->update(['sisa_cuti' => \App\Support\LeaveBalance::compute($employee)['remaining']]);
            }
        });
    }

    public function getAllCutiMasters($perPage = 10, $page = 1, $status = null)
    {
        $employeeId = auth()->user()->employee->id;
        $query = CutiMaster::with(['employee', 'employee.position', 'employee.division'])
            ->orderBy('created_at', 'DESC');

        \App\Support\AccessScope::apply($query, auth()->user());
        $query->where('employee_id', '!=', $employeeId);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    public function getCutiMasterByDivision($divisionId, $userId, $perPage = 10)
    {
        $userEmployee = \App\Models\Employee::where('user_id', $userId)->first();

        if (!$userEmployee || $userEmployee->division_id != $divisionId) {
            return collect();
        }

        // Get all employees in the same division except the current user
        $employeeIds = \App\Models\Employee::where('division_id', $divisionId)
            ->where('id', '!=', $userEmployee->id)
            ->pluck('id')
            ->toArray();

        return CutiMaster::with(['employee', 'employee.position'])
            ->whereIn('employee_id', $employeeIds)
            ->paginate($perPage);
    }

    public function updateCutiMaster(Cuti $cuti, $oldStatus = null)
    {
        // Find or create a CutiMaster record for this employee
        $cutiMaster = CutiMaster::firstOrNew(['employee_id' => $cuti->id_karyawan]);
        
        // Initialize cuti_id array if new record
        if (!$cutiMaster->exists) {
            $cutiMaster->cuti_id = [];
            $cutiMaster->total_cuti = 0;
            $cutiMaster->pending_count = 0;
            $cutiMaster->approved_count = 0;
            $cutiMaster->rejected_count = 0;
        }
        
        // Update status counts if updating status
        if ($oldStatus && $oldStatus !== $cuti->status) {
            // Decrement old status count
            if ($oldStatus === 'pending') $cutiMaster->pending_count--;
            if ($oldStatus === 'approved') $cutiMaster->approved_count--;
            if ($oldStatus === 'rejected') $cutiMaster->rejected_count--;
            
            // Increment new status count
            if ($cuti->status === 'pending') $cutiMaster->pending_count++;
            if ($cuti->status === 'approved') $cutiMaster->approved_count++;
            if ($cuti->status === 'rejected') $cutiMaster->rejected_count++;
        } 
        // If it's a new record, just increment the appropriate count
        elseif (!in_array($cuti->id, $cutiMaster->cuti_id)) {
            if ($cuti->status === 'pending') $cutiMaster->pending_count++;
            if ($cuti->status === 'approved') $cutiMaster->approved_count++;
            if ($cuti->status === 'rejected') $cutiMaster->rejected_count++;
            
            // Add the cuti ID to the array and increment total
            $cutiIds = $cutiMaster->cuti_id;
            $cutiIds[] = $cuti->id;
            $cutiMaster->cuti_id = $cutiIds;
            $cutiMaster->total_cuti++;
        }
        
        $cutiMaster->save();
    }
    
    public function removeCutiFromMaster(Cuti $cuti)
    {
        $cutiMaster = CutiMaster::where('employee_id', $cuti->id_karyawan)->first();
        
        if ($cutiMaster) {
            if ($cuti->status === 'pending') $cutiMaster->pending_count--;
            if ($cuti->status === 'approved') $cutiMaster->approved_count--;
            if ($cuti->status === 'rejected') $cutiMaster->rejected_count--;
            
            // Remove the cuti ID from the array
            $cutiIds = array_diff($cutiMaster->cuti_id, [$cuti->id]);
            $cutiMaster->cuti_id = array_values($cutiIds);
            
            // Decrement the total count
            $cutiMaster->total_cuti--;
            
            // Save or delete if empty
            if ($cutiMaster->total_cuti > 0) {
                $cutiMaster->save();
            } else {
                $cutiMaster->delete();
            }
        }
    }

    public function getAllCutiMastersFiltered($perPage = 10, $page = 1, $filters = [])
    {
        $employeeId = auth()->user()->employee->id;
        $query = CutiMaster::with(['employee', 'employee.position', 'employee.division']);
        
        \App\Support\AccessScope::apply($query, auth()->user());
        $query->where('employee_id', '!=', $employeeId);

        // Filter divisi - untuk memfilter data master sesuai divisi
        if (!empty($filters['division_id'])) {
            $query->whereHas('employee', function ($q) use ($filters) {
                $q->where('division_id', $filters['division_id']);
            });
        }

        // Filter karyawan - untuk memfilter data master sesuai employee
        if (!empty($filters['employee_id'])) {
            $query->where('employee_id', $filters['employee_id']);
        }

        // Filter status, type, dan date range - untuk data detail cuti
        if (!empty($filters['status']) || !empty($filters['type']) || !empty($filters['start_date']) || !empty($filters['end_date'])) {
            $employeesWithMatchingCuti = Cuti::query()
                ->when(!empty($filters['status']), function ($q) use ($filters) {
                    return $q->where('status', $filters['status']);
                })
                ->when(!empty($filters['type']), function ($q) use ($filters) {
                    return $q->where('type', $filters['type']);
                })
                ->when(!empty($filters['start_date']) && !empty($filters['end_date']), function ($q) use ($filters) {
                    return $q->whereBetween('tanggal_mulai_cuti', [$filters['start_date'], $filters['end_date']]);
                })
                ->pluck('id_karyawan')
                ->unique();

            $query->whereIn('employee_id', $employeesWithMatchingCuti);
            
            // Recalculate counts based on filters for detailed cuti data
            $query->addSelect([
                '*',
                'pending_count' => Cuti::selectRaw('COUNT(*)')
                    ->whereColumn('id_karyawan', 'cuti_master.employee_id')
                    ->where('status', 'pending')
                    ->when(!empty($filters['type']), function ($q) use ($filters) {
                        return $q->where('type', $filters['type']);
                    })
                    ->when(!empty($filters['start_date']) && !empty($filters['end_date']), function ($q) use ($filters) {
                        return $q->whereBetween('tanggal_mulai_cuti', [$filters['start_date'], $filters['end_date']]);
                    }),
                'approved_count' => Cuti::selectRaw('COUNT(*)')
                    ->whereColumn('id_karyawan', 'cuti_master.employee_id')
                    ->where('status', 'approved')
                    ->when(!empty($filters['type']), function ($q) use ($filters) {
                        return $q->where('type', $filters['type']);
                    })
                    ->when(!empty($filters['start_date']) && !empty($filters['end_date']), function ($q) use ($filters) {
                        return $q->whereBetween('tanggal_mulai_cuti', [$filters['start_date'], $filters['end_date']]);
                    }),
                'rejected_count' => Cuti::selectRaw('COUNT(*)')
                    ->whereColumn('id_karyawan', 'cuti_master.employee_id')
                    ->where('status', 'rejected')
                    ->when(!empty($filters['type']), function ($q) use ($filters) {
                        return $q->where('type', $filters['type']);
                    })
                    ->when(!empty($filters['start_date']) && !empty($filters['end_date']), function ($q) use ($filters) {
                        return $q->whereBetween('tanggal_mulai_cuti', [$filters['start_date'], $filters['end_date']]);
                    }),
            ]);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage()
        ];
    }

    public function getCutiByEmployeeWithFilters($employeeId, $page = 1, $perPage = 5, $filters = [])
    {
        $query = Cuti::with(['employee', 'approver'])
            ->where('id_karyawan', $employeeId)
            ->orderBy('tanggal_mulai_cuti', 'desc');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $query->whereBetween('tanggal_mulai_cuti', [$filters['start_date'], $filters['end_date']]);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ]
        ];
    }

    /** Query laporan cuti terfilter + ter-scope (CUT-16/17/18). */
    public function reportQuery(array $filters, \App\Models\User $user)
    {
        $query = Cuti::with(['employee', 'employee.position', 'employee.division', 'approver'])
            ->visibleTo($user)
            ->orderBy('created_at', 'DESC');

        if (!empty($filters['month'])) {
            $month = Carbon::createFromFormat('Y-m', $filters['month']);
            $filters['start_date'] = $month->copy()->startOfMonth()->toDateString();
            $filters['end_date'] = $month->copy()->endOfMonth()->toDateString();
        }

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $query->whereDate('tanggal_mulai_cuti', '<=', $filters['end_date'])
                ->whereDate('tanggal_selesai_cuti', '>=', $filters['start_date']);
        }

        foreach (['status', 'type'] as $col) {
            if (!empty($filters[$col])) {
                $query->where($col, $filters[$col]);
            }
        }

        if (!empty($filters['employee_id'])) {
            $query->where('id_karyawan', $filters['employee_id']);
        }

        if (!empty($filters['division_id'])) {
            $query->whereHas('employee', fn ($q) => $q->where('division_id', $filters['division_id']));
        }

        return $query;
    }
}
