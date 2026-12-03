<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Cuti;
use App\Models\User;
use App\Repositories\AttendanceRepository;
use App\Support\Geo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Exception;

class AttendanceService
{
    protected $repository;

    public function __construct(AttendanceRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getAllAttendances($employeeId = null, $startDate = null, $endDate = null, $allData = null)
    {
        return $this->repository->getAll($employeeId, $startDate, $endDate, $allData);
    }

    public function getAllAttendanceHistory($employeeId = null, $startDate = null, $endDate = null)
    {
        return $this->repository->getAttendanceHistory($employeeId, $startDate, $endDate);
    }

    public function getAttendanceById($id)
    {
        return $this->repository->findById($id);
    }

    protected function tz(): string
    {
        return config('hris.timezone', 'Asia/Jakarta');
    }

    /**
     * ABS-02: hitung jarak ke kantor. Jika titik kantor belum dikonfigurasi, jarak = null
     * dan absen dianggap di luar radius (wajib keterangan) — gagal aman, bukan gagal buka.
     *
     * @return array{distance:?int, outside:bool}
     */
    public function evaluateLocation(float $lat, float $lng): array
    {
        $office = config('hris.office');

        if ($office['latitude'] === null || $office['longitude'] === null) {
            return ['distance' => null, 'outside' => true];
        }

        $distance = (int) round(Geo::distanceMeters($lat, $lng, $office['latitude'], $office['longitude']));

        return ['distance' => $distance, 'outside' => $distance > $office['radius_meters']];
    }

    protected function requireNotes(?string $notes, string $message): string
    {
        $notes = trim((string) $notes);
        if ($notes === '') {
            throw ValidationException::withMessages(['notes' => [$message]]);
        }

        return $notes;
    }

    // ABS-01..03, ABS-12
    public function checkIn(User $user, array $data, UploadedFile $photo): Attendance
    {
        $employee = $user->employee;
        $now = Carbon::now($this->tz());
        $today = $now->toDateString();

        $incomplete = Attendance::where('employee_id', $employee->id)
            ->whereNotNull('check_in_time')
            ->whereNull('check_out_time')
            ->first();

        if ($incomplete) {
            throw new Exception('You have an incomplete check-out from a previous day. Please complete it before checking in again.');
        }

        $existingRecord = $this->repository->getStatusAttendance($employee->id);

        if ($existingRecord && $existingRecord->check_in_time) {
            throw new Exception('You have already checked in today');
        }

        $geo = $this->evaluateLocation((float) $data['latitude'], (float) $data['longitude']);
        $notes = $data['notes'] ?? null;
        if ($geo['outside']) {
            // ABS-03 / ABS-14 / ABS-15
            $notes = $this->requireNotes($notes, 'Keterangan wajib diisi karena Clock In dilakukan di luar radius kantor.');
        }

        $time = $now->format('H:i:s');
        $isLate = $time > config('hris.attendance.late_after');
        if ($isLate) {
            $notes = $this->requireNotes($notes, 'Keterangan wajib diisi karena Clock In dilakukan terlambat.');
        }

        $path = $photo->store('attendance-photos/' . $employee->id . '/' . $now->format('Y-m'), config('hris.attendance.photo_disk'));

        $payload = [
            'employee_id' => $employee->id,
            'date' => $today,
            'check_in_time' => $time,
            'check_in_location' => ['latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude']],
            'check_in_notes' => $notes,
            'check_in_photo' => $path,
            'check_in_distance' => $geo['distance'],
            'check_in_outside_radius' => $geo['outside'],
            'work_type' => $data['work_type'] ?? ($geo['outside'] ? 'remote' : 'office'),
            'status' => $isLate ? 'late' : 'present',
            'is_late' => $isLate,
            'ip_address' => request()?->ip(),
        ];

        $attendance = $existingRecord
            ? $this->repository->update($existingRecord->id, $payload)
            : $this->repository->create($payload);

        $attendance->warnings = $this->monthlyWarnings($user, $employee->id, 'late');

        return $attendance;
    }

    // ABS-04..07, ABS-12/13, ABS-16
    public function checkOut(User $user, array $data): Attendance
    {
        $employee = $user->employee;
        $now = Carbon::now($this->tz());

        $query = Attendance::where('employee_id', $employee->id)
            ->whereNotNull('check_in_time')
            ->whereNull('check_out_time');

        if (!empty($data['tanggal_absensi'])) {
            $query->whereDate('date', $data['tanggal_absensi']);
        }

        $record = $query->orderBy('date', 'desc')->first();

        if (!$record) {
            throw new Exception('You need to check in first before checking out');
        }

        $checkIn = Carbon::parse($record->date->toDateString() . ' ' . $record->check_in_time, $this->tz());
        $seconds = max(0, $checkIn->diffInSeconds($now));

        if ($seconds === 0) {
            throw new Exception('Work duration cannot be zero. Please check your check-in and check-out times.');
        }

        $workDuration = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);

        $notes = $data['notes'] ?? null;
        $minSeconds = config('hris.attendance.min_work_hours') * 3600;
        $isEarly = $seconds < $minSeconds;
        $isForgotten = $record->date->toDateString() !== $now->toDateString();
        $geo = $this->evaluateLocation((float) $data['latitude'], (float) $data['longitude']);

        if ($isForgotten) {
            $notes = $this->requireNotes($notes, 'Keterangan wajib diisi karena Clock Out dilakukan terlambat (lupa Clock Out).');
        } elseif ($isEarly) {
            $notes = $this->requireNotes($notes, 'Keterangan wajib diisi karena Clock Out sebelum genap ' . config('hris.attendance.min_work_hours') . ' jam kerja.');
        }

        if ($geo['outside']) {
            $notes = $this->requireNotes($notes, 'Keterangan wajib diisi karena Clock Out dilakukan di luar radius kantor.');
        }

        $isOvertime = !$isForgotten && !$isEarly && $now->format('H:i') > config('hris.attendance.overtime_after');

        $status = $record->is_late ? 'late' : ($isEarly ? 'early leaving' : 'present');

        $attendance = $this->repository->update($record->id, [
            'check_out_time' => $now->format('H:i:s'),
            'check_out_location' => ['latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude']],
            'check_out_notes' => $notes,
            'check_out_distance' => $geo['distance'],
            'check_out_outside_radius' => $geo['outside'],
            'work_duration' => $workDuration,
            'status' => $status,
            'is_early_leave' => $isEarly,
            'is_late_checkout' => $isForgotten,
            'is_overtime' => $isOvertime,
        ]);

        // ABS-07: reminder lembur (laporan lembur dibuat di OMS, bukan di aplikasi ini)
        $attendance->overtime_reminder = $isOvertime
            ? ['message' => 'Anda terindikasi lembur. Mohon isi laporan lembur di OMS.', 'url' => config('hris.attendance.oms_url')]
            : null;
        $attendance->warnings = $this->monthlyWarnings($user, $employee->id, 'early');

        return $attendance;
    }

    /**
     * ABS-12/13: warning personal jika terlambat / Clock Out dini lebih dari 3x dalam 1 bulan.
     * Hanya ke karyawan yang bersangkutan (eskalasi ke atasan/HR = Fase 2).
     *
     * @param 'late'|'early' $kind
     */
    public function monthlyWarnings(User $user, int $employeeId, string $kind): array
    {
        $column = $kind === 'late' ? 'is_late' : 'is_early_leave';
        $threshold = config('hris.attendance.warning_threshold');
        $now = Carbon::now($this->tz());

        $count = Attendance::where('employee_id', $employeeId)
            ->whereBetween('date', [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()])
            ->where($column, true)
            ->count();

        if ($count <= $threshold) {
            return [];
        }

        $message = $kind === 'late'
            ? "Peringatan: Anda sudah terlambat {$count}x bulan ini (batas {$threshold}x)."
            : "Peringatan: Anda sudah Clock Out sebelum " . config('hris.attendance.min_work_hours') . " jam kerja sebanyak {$count}x bulan ini (batas {$threshold}x).";

        try {
            // Satu notifikasi per jenis per hari agar tidak spam.
            $title = $kind === 'late' ? 'Peringatan Keterlambatan' : 'Peringatan Clock Out Dini';
            $already = \App\Models\Notification::where('user_id', $user->id)
                ->where('type', 'attendance_warning')
                ->where('title', $title)
                ->whereDate('created_at', $now->toDateString())
                ->exists();

            if (!$already) {
                app(NotificationService::class)->create($user->id, $title, $message, 'attendance_warning', ['count' => $count, 'kind' => $kind]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to create attendance warning: ' . $e->getMessage());
        }

        return [['kind' => $kind, 'count' => $count, 'message' => $message]];
    }

    public function photoStream(Attendance $attendance)
    {
        $disk = Storage::disk(config('hris.attendance.photo_disk'));

        if (!$attendance->check_in_photo || !$disk->exists($attendance->check_in_photo)) {
            return null;
        }

        return $disk->response($attendance->check_in_photo);
    }

    public function deleteAttendance($id)
    {
        return $this->repository->delete($id);
    }

    public function getStatusAttendance($employeeId)
    {
        return $this->repository->getStatusAttendance($employeeId);
    }

    public function getFilteredAttendances($employeeId = null, $divisionId = null, $startDate = null, $endDate = null)
    {
        return $this->repository->getFilteredAttendances($employeeId, $divisionId, $startDate, $endDate);
    }

    public function hasNotCheckedInToday($employeeId)
    {
        $today = Carbon::now($this->tz())->toDateString();

        $existingRecord = $this->repository->getStatusAttendance($employeeId, $today);

        $leaveStatuses = Attendance::LEAVE_STATUSES;

        if ($existingRecord && in_array($existingRecord->status, $leaveStatuses)) {
            return false;
        }

        return !$existingRecord || !$existingRecord->check_in_time;
    }

    public function handleNotCheckIn()
    {
        $now = Carbon::now($this->tz());
        $today = $now->toDateString();

        // Akhir pekan & cuti bersama bukan hari kerja: jangan tandai siapa pun 'absent'.
        if ($now->isWeekend() || \App\Models\CollectiveLeave::whereDate('date', $today)->exists()) {
            return;
        }

        $employees = \App\Models\Employee::whereHas('position', function ($query) {
            $query->whereNotIn('name', ['CEO', 'CCO', 'CMO', 'CTO', 'CFO']);
        })->get();

        foreach ($employees as $employee) {
            $attendance = $this->repository->getStatusAttendance($employee->id, $today);

            if (!$attendance || !$attendance->check_in_time) {
                $cuti = Cuti::where('id_karyawan', $employee->id)
                    ->whereDate('tanggal_mulai_cuti', '<=', $today)
                    ->whereDate('tanggal_selesai_cuti', '>=', $today)
                    ->where('status', 'approved')
                    ->first();

                $status = 'absent';

                if ($cuti) {
                    $status = $cuti->attendanceStatus();
                }

                $data = [
                    'employee_id' => $employee->id,
                    'date' => $today,
                    'status' => $status,
                ];

                $this->repository->create($data);
            }
        }
    }

    // ABS-09/10: rekap absensi bulanan per karyawan
    public function monthlyRecap(User $user, string $month, ?int $divisionId = null): array
    {
        $start = Carbon::createFromFormat('Y-m', $month, $this->tz())->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $employees = \App\Models\Employee::with(['division:id,name', 'position:id,name'])
            ->when($divisionId, fn ($q) => $q->where('division_id', $divisionId));
        $ids = \App\Support\AccessScope::employeeIds($user);
        if ($ids !== null) {
            $employees->whereIn('id', $ids);
        }
        $employees = $employees->orderBy('name')->get();

        $records = Attendance::whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('employee_id');

        return $employees->map(function ($employee) use ($records) {
            $rows = $records->get($employee->id, collect());

            return [
                'employee_id' => $employee->id,
                'name' => $employee->name,
                'division' => $employee->division?->name,
                'position' => $employee->position?->name,
                'present' => $rows->whereNotNull('check_in_time')->count(),
                'late' => $rows->where('is_late', true)->count(),
                'early_leave' => $rows->where('is_early_leave', true)->count(),
                'late_checkout' => $rows->where('is_late_checkout', true)->count(),
                'overtime' => $rows->where('is_overtime', true)->count(),
                'outside_radius' => $rows->filter(fn ($r) => $r->check_in_outside_radius || $r->check_out_outside_radius)->count(),
                'leave' => $rows->whereIn('status', Attendance::LEAVE_STATUSES)->count(),
                'absent' => $rows->where('status', 'absent')->count(),
            ];
        })->values()->all();
    }
}
