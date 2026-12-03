<?php

namespace App\Services;

use App\Repositories\LemburRepository;
use App\Models\Lemburan;
use App\Models\LemburanMaster;
use App\Models\Attendance;
use App\Models\Cuti;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LemburService
{
    protected $lemburRepository;

    public function __construct(LemburRepository $lemburRepository)
    {
        $this->lemburRepository = $lemburRepository;
    }

    public function getAllLemburan($startDate = null, $endDate = null)
    {
        $data = $this->lemburRepository->all($startDate, $endDate);
        
        $totalWaktuLemburan = 0;
        if ($startDate && $endDate) {
            $totalWaktuLemburan = Lemburan::whereDate('tgl_lembur', '>=', $startDate)
                ->whereDate('tgl_lembur', '<=', $endDate)
                ->sum('total_duration');
        } else {
            $totalWaktuLemburan = Lemburan::sum('total_duration');
        }
        
        return [
            'data' => $data,
            'total_lembur' => $totalWaktuLemburan
        ];
    }

    public function getByKaryawan($id, $startDate = null, $endDate = null)
    {
        $data = $this->lemburRepository->findByKaryawan($id, $startDate, $endDate);
        
        $totalWaktuLemburan = 0;
        if ($startDate && $endDate) {
            $totalWaktuLemburan = Lemburan::where('employee_id', $id)
                ->where('status', 'approved')
                ->whereDate('tgl_lembur', '>=', $startDate)
                ->whereDate('tgl_lembur', '<=', $endDate)
                ->sum('total_duration');
        } else {
            $totalWaktuLemburan = Lemburan::where('employee_id', $id)
                ->where('status', 'approved')
                ->sum('total_duration');
        }

        return [
            'data' => $data,
            'total_lembur' => $totalWaktuLemburan
        ];
    }
    
    public function getAllByKaryawan($id, $startDate = null, $endDate = null, $status = null)
    {
        return $this->lemburRepository->getAllByKaryawan($id, $startDate, $endDate, $status);
    }

    public function getLemburanById($id)
    {
        return $this->lemburRepository->findById($id);
    }

    public function createLemburan(Request $request)
    {
        $request->validate([
            'tgl_lembur' => 'required',
            'waktu_mulai' => 'required',
            'waktu_selesai' => 'required',
            'keterangan_pengerjaan' => 'required',
            'ttd_karyawan' => 'nullable',
            'ttd_atasan' => 'nullable',
        ], [
            'tgl_lembur.required' => 'Tanggal lembur wajib diisi',
            'waktu_mulai.required' => 'Waktu mulai wajib diisi',
            'waktu_selesai.required' => 'Waktu selesai wajib diisi',
            'keterangan_pengerjaan.required' => 'Keterangan pengerjaan wajib diisi',
        ]);

        $data = [
            'tgl_lembur' => $request->tgl_lembur,
            'waktu_mulai' => $request->waktu_mulai,
            'waktu_selesai' => $request->waktu_selesai,
            'keterangan_pengerjaan' => $request->keterangan_pengerjaan,
            'ttd_karyawan' => $request->ttd_karyawan,
            'ttd_atasan' => $request->ttd_atasan,
            'employee_id' => $request->employee_id,
            'total_duration' => $request->total_duration,
        ];

        return $this->lemburRepository->create($data);
    }

    public function updateLemburan(Request $request, Lemburan $lemburan)
    {
        $request->validate([
            'tgl_lembur' => 'required|date',
            'waktu_mulai' => 'required',
            'waktu_selesai' => 'required',
            'keterangan_pengerjaan' => 'required|string',
            'ttd_karyawan' => 'nullable|string',
            'ttd_atasan' => 'nullable|string'
        ], [
            'tgl_lembur.required' => 'Tanggal lembur wajib diisi',
            'waktu_mulai.required' => 'Waktu mulai wajib diisi',
            'waktu_selesai.required' => 'Waktu selesai wajib diisi',
            'keterangan_pengerjaan.required' => 'Keterangan pengerjaan wajib diisi',
            'tgl_lembur.date' => 'Tanggal lembur harus berupa tanggal',
        ]);

        $data = [
            'tgl_lembur' => $request->tgl_lembur,
            'waktu_mulai' => $request->waktu_mulai,
            'waktu_selesai' => $request->waktu_selesai,
            'keterangan_pengerjaan' => $request->keterangan_pengerjaan,
            'ttd_karyawan' => $request->ttd_karyawan,
            'ttd_atasan' => $request->ttd_atasan,
            'total_duration' => $request->total_duration,
        ];

        return $this->lemburRepository->update($lemburan, $data);
    }

    public function deleteLemburan(Lemburan $lemburan)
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

            if (empty($currentIds)) {
                $lemburanMaster->delete();
            } else {
                $newTotal = max(0, (int)$lemburanMaster->total_lemburan - (int)$durationToRemove);

                $lemburanMaster->update([
                    'lemburan_id' => $currentIds,
                    'total_lemburan' => $newTotal
                ]);
            }
        }

        $result = $lemburan->delete();
        event(new \App\Events\LemburanDeleted($lemburanId, $employeeId));

        return $result;
    }

    public function updateStatus(Lemburan $lemburan, $status, $alasanPenolakan = null)
    {
        if ($status === 'rejected' && !$alasanPenolakan) {
            throw new \InvalidArgumentException('Alasan penolakan wajib diisi untuk status rejected');
        }

        if ($status === 'rejected') {
            request()->merge(['alasan_penolakan' => $alasanPenolakan]);
        }

        return $this->lemburRepository->updateStatus($lemburan, $status);
    }

    public function getStats($employeeId)
    {
        $now = now();
        $startOfMonth = $now->copy()->startOfMonth()->toDateString();
        $endOfMonth = $now->copy()->endOfMonth()->toDateString();
        $user = auth()->user();
        $isHR = $user->employee->position->name === 'HR';
        $isExecutive = in_array($user->employee->position->name, ['CEO', 'CMO', 'CCO', 'CTO']);

        $totalWaktuLemburan = Lemburan::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereDate('tgl_lembur', '>=', $startOfMonth)
            ->whereDate('tgl_lembur', '<=', $endOfMonth)
            ->sum('total_duration');

        $sisaCuti = Employee::where('id', $employeeId)->sum('sisa_cuti');

        $result = [
            'total_lembur' => $totalWaktuLemburan,
            'sisa_cuti' => $sisaCuti,
        ];

        if ($isExecutive) {
            $today = now()->toDateString();
            
            $totalHadir = Attendance::whereIn('status', ['present', 'late'])
                ->whereDate('date', $today)
                ->count();
                
            $totalSakit = Cuti::where('type', 'sakit')
                ->where('status', 'approved')
                ->where(function($query) use ($today) {
                    $query->whereDate('tanggal_mulai_cuti', '<=', $today)
                          ->whereDate('tanggal_selesai_cuti', '>=', $today);
                })
                ->count();
                
            $totalCuti = Cuti::where('type', 'cuti')
                ->where('status', 'approved')
                ->where(function($query) use ($today) {
                    $query->whereDate('tanggal_mulai_cuti', '<=', $today)
                          ->whereDate('tanggal_selesai_cuti', '>=', $today);
                })
                ->count();
                
            $totalIzin = Cuti::where('type', 'izin')
                ->where('status', 'approved')
                ->where(function($query) use ($today) {
                    $query->whereDate('tanggal_mulai_cuti', '<=', $today)
                          ->whereDate('tanggal_selesai_cuti', '>=', $today);
                })
                ->count();

            $result = array_merge($result, [
                'today' => $today,
                'total_karyawan_sakit' => $totalSakit,
                'total_karyawan_cuti' => $totalCuti,
                'total_karyawan_izin' => $totalIzin,
                'total_karyawan_hadir' => $totalHadir,
            ]);
        }

        if ($isHR) {
            unset($result['total_lembur']);
        }

        return $result;
    }

    public function getLemburanMasterByEmployee($employeeId)
    {
        $lemburanCollection = $this->lemburRepository->getLemburanMasterByEmployeeId($employeeId);

        if (!$lemburanCollection || $lemburanCollection->isEmpty()) {
            return null;
        }

        return [
            'master' => $lemburanCollection,
            'lemburan_data' => $lemburanCollection
        ];
    }

    public function getLemburanMasterByDivision($divisionId, $userId, $perPage = 10)
    {
        $data = $this->lemburRepository->getLemburanMasterByDivision($divisionId, $userId, $perPage);

        $currentMonthTotalLemburan = [];
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();
        $employeeIds = LemburanMaster::pluck('employee_id')->unique()->toArray();
        
        foreach ($employeeIds as $employeeId) {
            $duration = Lemburan::where('employee_id', $employeeId)
                ->where('status', 'approved')
                ->whereBetween('tgl_lembur', [$startOfMonth, $endOfMonth])
                ->sum('total_duration');
                
            $currentMonthTotalLemburan[$employeeId] = $duration;
        }

        return [
            'data' => $data,
            'total_lemburan' => $currentMonthTotalLemburan
        ];
    }

    public function getAllLemburanMasters($perPage = 5)
    {
        $data = $this->lemburRepository->getAllLemburanMasters($perPage);

        $currentMonthTotalLemburan = [];
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();
        $employeeIds = LemburanMaster::pluck('employee_id')->unique()->toArray();
        
        foreach ($employeeIds as $employeeId) {
            $duration = Lemburan::where('employee_id', $employeeId)
                ->where('status', 'approved')
                ->whereBetween('tgl_lembur', [$startOfMonth, $endOfMonth])
                ->sum('total_duration');
                
            $currentMonthTotalLemburan[$employeeId] = $duration;
        }

        return [
            'data' => $data,
            'total_lemburan' => $currentMonthTotalLemburan
        ];
    }

    public function getAllLemburanMastersFiltered(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        
        $query = LemburanMaster::with(['employee.division', 'employee.position']);
        
        if ($request->filled('division_id')) {
            $query->whereHas('employee', function($q) use ($request) {
                $q->where('division_id', $request->division_id);
            });
        }
        
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        
        $data = $query->orderBy('id', 'asc')->paginate($perPage);
        
        $currentMonthTotalLemburan = [];
        $employeeIds = $data->pluck('employee_id')->toArray();
        
        foreach ($employeeIds as $employeeId) {
            $lemburanQuery = Lemburan::where('employee_id', $employeeId);
            
            if ($request->filled('status')) {
                $lemburanQuery->where('status', $request->status);
            } else {
                $lemburanQuery->where('status', 'approved');
            }
            
            if ($request->filled('month')) {
                $currentYear = now()->year;
                $month = (int)$request->month;
                $startDate = "{$currentYear}-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
                $endDate = date('Y-m-t', strtotime($startDate));
                $lemburanQuery->whereBetween('tgl_lembur', [$startDate, $endDate]);
            } else {
                $startOfMonth = now()->startOfMonth()->toDateString();
                $endOfMonth = now()->endOfMonth()->toDateString();
                $lemburanQuery->whereBetween('tgl_lembur', [$startOfMonth, $endOfMonth]);
            }
            
            $duration = $lemburanQuery->sum('total_duration');
            $currentMonthTotalLemburan[$employeeId] = $duration;
        }

        return [
            'data' => $data,
            'total_lemburan' => $currentMonthTotalLemburan
        ];
    }

    public function getReportGrouped(Request $request)
    {
        $query = Lemburan::with(['employee.division', 'employee.position']);
        
        if ($request->filled('division_id')) {
            $query->whereHas('employee', function($q) use ($request) {
                $q->where('division_id', $request->division_id);
            });
        }
        
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        
        if ($request->filled('month')) {
            $currentYear = now()->year;
            $month = (int)$request->month;
            $startDate = "{$currentYear}-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
            $endDate = date('Y-m-t', strtotime($startDate));
            $query->whereBetween('tgl_lembur', [$startDate, $endDate]);
        }
        
        $allLemburans = $query->get();
        $summary = [
            'total_lemburan' => $allLemburans->count(),
            'approved_lemburan' => $allLemburans->where('status', 'approved')->count(),
            'pending_lemburan' => $allLemburans->where('status', 'pending')->count(),
            'rejected_lemburan' => $allLemburans->where('status', 'rejected')->count(),
            'total_hours' => floor($allLemburans->where('status', 'approved')->sum('total_duration') / 60),
            'total_minutes' => $allLemburans->where('status', 'approved')->sum('total_duration') % 60,
        ];

        return $summary;
    }

    public function exportLemburanReport(Request $request)
    {
        $format = $request->get('format', 'excel');
        $filename = 'lemburan_report_' . now()->format('Y_m_d_H_i_s') . '.' . ($format === 'excel' ? 'xlsx' : 'pdf');
        
        $query = Lemburan::with(['employee.division', 'employee.position']);
        
        if ($request->filled('division_id')) {
            $query->whereHas('employee', function($q) use ($request) {
                $q->where('division_id', $request->division_id);
            });
        }
        
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        
        if ($request->filled('month')) {
            $currentYear = now()->year;
            $month = (int)$request->month;
            $startDate = "{$currentYear}-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
            $endDate = date('Y-m-t', strtotime($startDate));
            $query->whereBetween('tgl_lembur', [$startDate, $endDate]);
        }
        
        $lemburanData = $query->orderBy('employee_id')
                            ->orderBy('tgl_lembur', 'desc')
                            ->get();
        
        $lemburanArray = $lemburanData->map(function($lemburan) {
            return [
                'id' => $lemburan->id,
                'employee_id' => $lemburan->employee_id,
                'tgl_lembur' => $lemburan->tgl_lembur,
                'waktu_mulai' => $lemburan->waktu_mulai,
                'waktu_selesai' => $lemburan->waktu_selesai,
                'total_duration' => $lemburan->total_duration,
                'keterangan_pengerjaan' => $lemburan->keterangan_pengerjaan,
                'status' => $lemburan->status,
                'alasan_penolakan' => $lemburan->alasan_penolakan,
                'employee' => [
                    'id' => $lemburan->employee->id,
                    'name' => $lemburan->employee->name,
                    'division' => [
                        'id' => $lemburan->employee->division->id ?? null,
                        'name' => $lemburan->employee->division->name ?? '',
                    ],
                    'position' => [
                        'id' => $lemburan->employee->position->id ?? null,
                        'name' => $lemburan->employee->position->name ?? '',
                    ]
                ]
            ];
        })->groupBy('employee_id')->toArray();
        
        $filters = [
            'division_id' => $request->division_id,
            'employee_id' => $request->employee_id,
            'status' => $request->status,
            'month' => $request->month,
        ];
        
        \App\Jobs\ProcessLemburanExport::dispatch($lemburanArray, $format, $filename, $filters);
        
        return [
            'download_url' => url('storage/exports/' . $filename),
            'filename' => $filename
        ];
    }

    public function getReportDetails(Request $request)
    {
        $query = Lemburan::with(['employee.division', 'employee.position']);
        
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }
        
        // Apply other filters as needed
        
        return $query->orderBy('tgl_lembur', 'desc')->get();
    }
}