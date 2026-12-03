<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessAttendanceExport;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\Attendance;
use App\Models\Cuti;
use App\Support\AccessScope;
use App\Support\Csv;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    protected $service;

    public function __construct(AttendanceService $service)
    {
        $this->service = $service;
    }

    public function index(Request $request)
    {
        try {
            $employeeId = $request->query('employee_id');
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');
            $allData = $request->query('all_data');

            $attendances = $this->service->getAllAttendances($employeeId, $startDate, $endDate, $allData);

            return response()->json([
                'message' => 'Attendance records retrieved successfully',
                'data' => $attendances->items(),
                'pagination' => [
                    'total' => $attendances->total(),
                    'per_page' => $attendances->perPage(),
                    'current_page' => $attendances->currentPage(),
                    'last_page' => $attendances->lastPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving attendance records: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve attendance records',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function history(Request $request)
    {
        try {
            $employeeId = $request->query('employee_id');
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');

            $attendances = $this->service->getAllAttendanceHistory($employeeId, $startDate, $endDate);

            return response()->json([
                'message' => 'Attendance history retrieved successfully',
                'data' => $attendances,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve attendance history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /** Terima lat/lng langsung, atau dari field `location` (JSON string) seperti klien lama. */
    protected function normalizeLocation(Request $request): void
    {
        if ($request->filled('latitude') && $request->filled('longitude')) {
            return;
        }

        $raw = $request->input('location');
        $loc = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);

        if (is_array($loc)) {
            $request->merge([
                'latitude' => $loc['latitude'] ?? $loc['lat'] ?? null,
                'longitude' => $loc['longitude'] ?? $loc['lng'] ?? $loc['lon'] ?? null,
            ]);
        }
    }

    /** GEN-07: employee_id (jika dikirim klien lama) hanya boleh milik user yang login. */
    protected function ownEmployeeOrFail(Request $request)
    {
        $employee = $request->user()->employee;

        if (!$employee || ($request->filled('employee_id') && (int) $request->employee_id !== $employee->id)) {
            abort(response()->json(['message' => 'Forbidden'], 403));
        }

        return $employee;
    }

    /** Endpoint Clock In/Out lama sudah tidak dipakai (lihat routes/api.php). */
    public function retired()
    {
        return response()->json([
            'message' => 'Endpoint ini sudah tidak dipakai. Clock In/Out dilakukan lewat aplikasi (PUT /api/records/attendance/{id}).',
        ], 410);
    }

    public function checkIn(Request $request)
    {
        try {
            $this->ownEmployeeOrFail($request);
            $this->normalizeLocation($request);

            $data = $request->validate([
                // ABS-01: selfie wajib berupa file hasil capture kamera; tidak ada input URL/path
                'photo' => 'required|file|image|mimes:jpeg,jpg,png|max:5120',
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'notes' => 'nullable|string|max:1000',
                'work_type' => 'nullable|string|max:50',
            ]);

            $attendance = $this->service->checkIn($request->user(), $data, $request->file('photo'));

            return response()->json([
                'message' => 'Check-in successful',
                'data' => $attendance,
                'warnings' => $attendance->warnings ?? [],
            ], 201);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Check-in failed: ' . $e->getMessage());

            return response()->json([
                'error' => 'Check-in failed',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function checkOut(Request $request)
    {
        try {
            $this->ownEmployeeOrFail($request);
            $this->normalizeLocation($request);

            $data = $request->validate([
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'notes' => 'nullable|string|max:1000',
                'tanggal_absensi' => 'nullable|date',
            ]);

            $attendance = $this->service->checkOut($request->user(), $data);

            return response()->json([
                'message' => 'Check-out successful',
                'data' => $attendance,
                'overtime_reminder' => $attendance->overtime_reminder ?? null,
                'warnings' => $attendance->warnings ?? [],
            ], 200);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Check-out failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Check-out failed',
                'error' => $e->getMessage()
            ], 400);
        }
    }

    public function show($id)
    {
        try {
            $attendance = $this->service->getAttendanceById($id);

            if (!AccessScope::canViewEmployee(auth()->user(), $attendance->employee_id)) {
                return response()->json(['message' => 'Forbidden'], 403);
            }

            return response()->json([
                'message' => 'Attendance record retrieved successfully',
                'data' => $attendance
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving attendance record: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve attendance record',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    public function destroy($id)
    {
        try {
            if (!auth()->user()->isHr()) {
                return response()->json(['message' => 'Forbidden'], 403);
            }

            \App\Services\AuditLogger::approval(\App\Models\Attendance::findOrFail($id), 'deleted', auth()->user(), null, null);
            $this->service->deleteAttendance($id);

            return response()->json([
                'message' => 'Attendance record deleted successfully'
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error deleting attendance record: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to delete attendance record',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getTodayStatus(Request $request)
    {
        try {
            $employeeId = $request->user()->employee?->id;

            if (!$employeeId) {
                return response()->json([
                    'message' => 'Employee not found'
                ], 400);
            }

            if ($request->filled('employee_id') && (int) $request->query('employee_id') !== $employeeId) {
                return response()->json(['message' => 'Forbidden'], 403);
            }

            $hasNotCheckedIn = \App\Models\Attendance::where('employee_id', $employeeId)
                ->whereDate('date', Carbon::now(config('hris.timezone'))->toDateString())
                ->doesntExist();

            if ($hasNotCheckedIn) {
                $incompleteCheckouts = \App\Models\Attendance::where('employee_id', $employeeId)
                    ->whereNotNull('check_in_time')
                    ->whereNull('check_out_time')
                    ->orderBy('date', 'asc')
                    ->get();

                $today = Carbon::now(config('hris.timezone'))->toDateString();

                if ($incompleteCheckouts->count() > 0) {
                    $incompleteCheckout = $incompleteCheckouts->first();
                    $incompleteDate = Carbon::parse($incompleteCheckout->date)->format('Y-m-d');
                    $status = $incompleteDate === $today ? 'checked_in' : 'needs_checkout';
                    
                    return response()->json([
                        'message' => 'Found incomplete checkout',
                        'data' => $incompleteCheckout,
                        'status' => $status,
                        'today' => $today,
                        'incomplete_date' => $incompleteDate,
                        'pending_checkouts' => $incompleteCheckouts->count()
                    ], 200);
                }
            }

            $attendance = $this->service->getStatusAttendance($employeeId);

            return response()->json([
                'message' => 'Today\'s attendance status retrieved successfully',
                'data' => $attendance,
                'status' => $this->determineAttendanceStatus($attendance)
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving today\'s attendance status: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve today\'s attendance status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ABS-11: export rekap absensi ke CSV. Hanya Atasan (divisi sendiri) dan HR (semua);
     * Karyawan/Finance ditolak di level route + dicek ulang di sini.
     */
    public function exportAttendance(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role(), ['hr', 'atasan', 'c_level'], true)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
            'month' => 'nullable|date_format:Y-m',
            'employeeId' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
            'divisionId' => 'nullable|integer',
            'division_id' => 'nullable|integer',
        ]);

        $employeeId = $request->input('employee_id', $request->input('employeeId'));
        $divisionId = $request->input('division_id', $request->input('divisionId'));

        if ($employeeId && !AccessScope::canViewEmployee($user, $employeeId)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $month = $request->input('month');
        $start = $request->input('start_date', $request->input('startDate'));
        $end = $request->input('end_date', $request->input('endDate'));
        if ($month && !$start && !$end) {
            $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
        }
        if (!$start && !$end) {
            $start = now()->startOfMonth()->toDateString();
            $end = now()->endOfMonth()->toDateString();
        }

        $records = app(\App\Repositories\AttendanceRepository::class)
            ->getFilteredAttendancesForExport($employeeId, $divisionId, $start, $end);

        \App\Services\ActivityLogger::readMany('attendances');

        $rows = $records->map(fn ($a) => [
            optional($a->date)->toDateString(),
            $a->employee?->name,
            $a->employee?->division?->name,
            $a->employee?->position?->name,
            $a->check_in_time,
            $a->check_out_time,
            $a->work_duration,
            $a->status,
            $a->is_late ? 'Ya' : 'Tidak',
            $a->is_early_leave ? 'Ya' : 'Tidak',
            $a->check_in_outside_radius ? 'Ya' : 'Tidak',
            $a->check_in_notes,
            $a->check_out_notes,
        ]);

        return Csv::download(
            'rekap_absensi_' . now()->format('Ymd_His') . '.csv',
            ['Tanggal', 'Nama', 'Divisi', 'Posisi', 'Clock In', 'Clock Out', 'Durasi', 'Status', 'Terlambat', 'Clock Out Dini', 'Clock In di Luar Radius', 'Keterangan Clock In', 'Keterangan Clock Out'],
            $rows
        );
    }

    /** ABS-09/10: rekap bulanan (JSON). */
    public function monthlyRecap(Request $request)
    {
        $data = $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'division_id' => 'nullable|integer',
        ]);

        $recap = $this->service->monthlyRecap(
            $request->user(),
            $data['month'] ?? now(config('hris.timezone'))->format('Y-m'),
            $data['division_id'] ?? null
        );

        return response()->json(['message' => 'Attendance recap retrieved successfully', 'data' => $recap]);
    }

    /** ABS-01: foto selfie hanya bisa dilihat pemilik, atasan divisi, atau HR. */
    public function photo($id)
    {
        $attendance = \App\Models\Attendance::findOrFail($id);

        if (!AccessScope::canViewEmployee(auth()->user(), $attendance->employee_id)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $response = $this->service->photoStream($attendance);

        return $response ?? response()->json(['message' => 'Photo not found'], 404);
    }

    public function getAttendanceReport(Request $request)
    {
        try {
            $today = now()->toDateString();
            $yesterday = now()->subDay()->toDateString();

            $scoped = fn () => AccessScope::apply(Attendance::query(), $request->user());

            $totalHadir = $scoped()->whereIn('status', ['present', 'late'])
                ->whereDate('date', $today)
                ->count();

            $totalTerlambat = $scoped()->where('status', 'late')
                ->whereDate('date', $today)
                ->count();

            $totalAbsent = $scoped()->where('status', 'absent')
                ->whereDate('date', $yesterday)
                ->count();

            $averageCheckInTime = $scoped()->whereDate('date', $today)
                ->whereNotNull('check_in_time')
                ->avg('check_in_time');

            if ($averageCheckInTime) {
                $averageCheckInTime = Carbon::parse($averageCheckInTime)->format('H:i:s');
            } else {
                $averageCheckInTime = '00:00:00';
            }

            return response()->json([
                'message' => 'Attendance report retrieved successfully',
                'data' => [
                    'total_hadir' => $totalHadir,
                    'total_terlambat' => $totalTerlambat,
                    // 'total_sakit' => $totalSakit,
                    // 'total_cuti' => $totalCuti,
                    // 'total_izin' => $totalIzin,
                    'average_check_in_time' => $averageCheckInTime,
                    'total_absent' => $totalAbsent,
                ]
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving attendance report: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve attendance report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    protected function determineAttendanceStatus($attendance)
    {
        if (!$attendance) {
            return 'not_checked_in';
        }

        if ($attendance->check_in_time && !$attendance->check_out_time) {
            return 'checked_in';
        }

        if ($attendance->check_in_time && $attendance->check_out_time) {
            return 'checked_out';
        }

        return 'unknown';
    }

    public function checkAttendanceStatus(Request $request)
    {
        try {
            $employeeId = $this->ownEmployeeOrFail($request)->id;
            $hasNotCheckedIn = $this->service->hasNotCheckedInToday($employeeId);
            $currentTime = Carbon::now(config('hris.timezone'))->format('H:i:s');
            $isWorkingHours = Carbon::createFromFormat('H:i:s', $currentTime)->between(
                Carbon::createFromFormat('H:i:s', '07:00:00'),
                Carbon::createFromFormat('H:i:s', '17:30:00')
            );

            $incompleteCheckout = \App\Models\Attendance::where('employee_id', $employeeId)
                ->whereNotNull('check_in_time')
                ->whereNull('check_out_time')
                ->first();

            $today = Carbon::now(config('hris.timezone'))->toDateString();
            $needsCheckOut = false;
            
            if ($incompleteCheckout) {
                $needsCheckOut = $incompleteCheckout->date !== $today && $isWorkingHours;
            }

            return response()->json([
                'needs_check_out' => $needsCheckOut,
                'needs_check_in' => $hasNotCheckedIn && $isWorkingHours,
                'is_working_hours' => $isWorkingHours,
                'current_time' => $currentTime
            ], 200);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error checking attendance status: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to check attendance status',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
