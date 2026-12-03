<?php

namespace App\Services;

use App\Mail\LeaveDecisionMail;
use App\Models\Attendance;
use App\Models\CollectiveLeave;
use App\Models\Cuti;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

// Seluruh aturan bisnis modul cuti: validasi pengajuan, approval berjenjang atasan -> HR, saldo cuti, cuti bersama
class LeaveService
{
    public function __construct(
        protected CutiService $cutiService,
        protected NotificationService $notifications
    ) {
    }

    protected function tz(): string
    {
        return config('hris.timezone');
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    // perhitungan hari / saldo

    /** Hari kerja (Senin-Jumat) dalam rentang, tidak termasuk tanggal cuti bersama. */
    public function workingDays(Carbon $start, Carbon $end): int
    {
        $holidays = CollectiveLeave::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')->map(fn ($d) => $d->toDateString())->all();

        $days = 0;
        foreach (CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()) as $date) {
            if (!$date->isWeekend() && !in_array($date->toDateString(), $holidays, true)) {
                $days++;
            }
        }

        return $days;
    }

    /** Hari cuti tahunan yang sedang menunggu approval (dicadangkan agar tidak bisa diajukan dobel). */
    public function reservedDays(Employee $employee, ?int $exceptCutiId = null): int
    {
        return (int) Cuti::where('id_karyawan', $employee->id)
            ->where('type', Cuti::TYPE_TAHUNAN)
            ->where('status', 'pending')
            ->when($exceptCutiId, fn ($q) => $q->where('id', '!=', $exceptCutiId))
            ->sum('days');
    }

    public function availableBalance(Employee $employee, ?int $exceptCutiId = null): int
    {
        return max(0, (int) $employee->sisa_cuti - $this->reservedDays($employee, $exceptCutiId));
    }

    // pengajuan

    /** @return array{days:int} */
    protected function validateRequest(Employee $employee, string $type, Carbon $start, Carbon $end, bool $hasAttachment, ?int $exceptCutiId = null): array
    {
        if ($end->lt($start)) {
            $this->fail('tanggal_cuti', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $days = $this->workingDays($start, $end);
        if ($days === 0) {
            $this->fail('tanggal_cuti', 'Rentang tanggal tidak mengandung hari kerja.');
        }

        $overlap = Cuti::where('id_karyawan', $employee->id)
            ->where('status', '!=', 'rejected')
            ->when($exceptCutiId, fn ($q) => $q->where('id', '!=', $exceptCutiId))
            ->whereDate('tanggal_mulai_cuti', '<=', $end->toDateString())
            ->whereDate('tanggal_selesai_cuti', '>=', $start->toDateString())
            ->exists();
        if ($overlap) {
            $this->fail('tanggal_cuti', 'Tanggal cuti bertabrakan dengan pengajuan cuti lain.');
        }

        $leave = config('hris.leave');

        if ($type === Cuti::TYPE_TAHUNAN) {
            // CUT-02
            if ($days > $leave['max_days_per_request']) {
                $this->fail('tanggal_cuti', "Maksimal pengajuan cuti adalah {$leave['max_days_per_request']} hari kerja per pengajuan.");
            }
            // CUT-03: diajukan paling lambat H-5 hari kerja
            $earliest = Carbon::now($this->tz())->startOfDay()->addWeekdays($leave['min_notice_workdays']);
            if ($start->lt($earliest)) {
                $this->fail('tanggal_cuti', "Pengajuan cuti harus dilakukan minimal {$leave['min_notice_workdays']} hari kerja sebelum tanggal cuti (H-{$leave['min_notice_workdays']}). Untuk cuti mendadak/darurat, ajukan via email menggunakan template.");
            }
            // sistem cek sisa saldo
            $available = $this->availableBalance($employee, $exceptCutiId);
            if ($days > $available) {
                $this->fail('tanggal_cuti', "Sisa cuti tidak cukup (tersedia {$available} hari, diajukan {$days} hari).");
            }
        }

        if ($type === Cuti::TYPE_SAKIT && !$hasAttachment) {
            // CUT-13
            $this->fail('attachment', 'Surat keterangan dokter/rumah sakit wajib diunggah untuk cuti sakit.');
        }

        if ($type === Cuti::TYPE_MELAHIRKAN) {
            $calendarDays = $start->diffInDays($end) + 1;
            if ($calendarDays > $leave['maternity_max_days']) {
                $this->fail('tanggal_cuti', "Durasi cuti melahirkan melebihi batas {$leave['maternity_max_days']} hari.");
            }
        }

        return ['days' => $days];
    }

    /** Karyawan/Finance -> atasan divisi dulu bila ada; selain itu langsung HR. */
    protected function initialStage(User $requester, Employee $employee): string
    {
        if (in_array($requester->role(), ['karyawan', 'finance'], true) && $this->heads($employee)->isNotEmpty()) {
            return 'head';
        }

        return 'hr';
    }

    protected function heads(Employee $employee)
    {
        return User::whereHas('employee', fn ($q) => $q->where('division_id', $employee->division_id)->where('id', '!=', $employee->id))
            ->with('employee.position')->get()
            ->filter(fn (User $u) => $u->role() === 'atasan')->values();
    }

    public function submit(User $user, array $data, ?UploadedFile $attachment = null): Cuti
    {
        $employee = $user->employee;
        $start = Carbon::parse($data['tanggal_mulai_cuti'], $this->tz())->startOfDay();
        $end = Carbon::parse($data['tanggal_selesai_cuti'], $this->tz())->startOfDay();

        ['days' => $days] = $this->validateRequest($employee, $data['type'], $start, $end, (bool) $attachment);

        $path = $attachment?->store('leave-attachments/' . $employee->id, config('hris.attendance.photo_disk'));

        $cuti = DB::transaction(function () use ($user, $employee, $data, $start, $end, $days, $path) {
            $cuti = Cuti::create([
                'id_karyawan' => $employee->id,
                'judul' => $data['judul'],
                'keterangan' => $data['keterangan'],
                'tanggal_mulai_cuti' => $start,
                'tanggal_selesai_cuti' => $end,
                'type' => $data['type'],
                'status' => 'pending',
                'approval_stage' => $this->initialStage($user, $employee),
                'days' => $days,
                'attachment_path' => $path,
            ]);

            $this->cutiService->updateCutiMaster($cuti);
            AuditLogger::approval($cuti, 'submitted', $user, null, 'pending');

            return $cuti;
        });

        $cuti->load('employee');
        $this->notifyApprovers($cuti);
        event(new \App\Events\CutiCreated($cuti));

        return $cuti;
    }

    /** Pemilik boleh mengubah pengajuan selama masih pending dan belum diproses atasan. */
    public function updatePending(User $user, Cuti $cuti, array $data, ?UploadedFile $attachment = null): Cuti
    {
        if ($cuti->status !== 'pending' || $cuti->head_approved_by) {
            $this->fail('status', 'Pengajuan yang sudah diproses tidak dapat diubah.');
        }

        $employee = $cuti->employee;
        $start = Carbon::parse($data['tanggal_mulai_cuti'] ?? $cuti->tanggal_mulai_cuti, $this->tz())->startOfDay();
        $end = Carbon::parse($data['tanggal_selesai_cuti'] ?? $cuti->tanggal_selesai_cuti, $this->tz())->startOfDay();
        $type = $data['type'] ?? $cuti->type;

        ['days' => $days] = $this->validateRequest($employee, $type, $start, $end, (bool) ($attachment || $cuti->attachment_path), $cuti->id);

        $payload = [
            'judul' => $data['judul'] ?? $cuti->judul,
            'keterangan' => $data['keterangan'] ?? $cuti->keterangan,
            'tanggal_mulai_cuti' => $start,
            'tanggal_selesai_cuti' => $end,
            'type' => $type,
            'days' => $days,
        ];
        if ($attachment) {
            $payload['attachment_path'] = $attachment->store('leave-attachments/' . $employee->id, config('hris.attendance.photo_disk'));
        }

        $cuti->update($payload);
        AuditLogger::approval($cuti, 'edited', $user, 'pending', 'pending');
        event(new \App\Events\CutiUpdated($cuti));

        return $cuti->refresh();
    }

    // approval

    public function requesterIsHr(Cuti $cuti): bool
    {
        return strtolower($cuti->employee?->position?->name ?? '') === 'hr';
    }

    public function canDecide(User $actor, Cuti $cuti): bool
    {
        $actorEmployee = $actor->employee;
        if ($cuti->status !== 'pending' || !$actorEmployee || $actorEmployee->id === $cuti->id_karyawan) {
            return false; // tidak boleh approve pengajuan sendiri
        }

        if ($cuti->approval_stage === 'head') {
            return $actor->role() === 'atasan'
                && $actorEmployee->division_id === $cuti->employee->division_id;
        }

        if ($cuti->approval_stage === 'hr') {
            return $this->requesterIsHr($cuti) ? $actor->isCLevel() : $actor->isHr();
        }

        return false;
    }

    /** Pengajuan yang sedang menunggu aksi user ini. */
    public function awaitingActor(User $actor)
    {
        $query = Cuti::with(['employee', 'employee.position', 'employee.division'])
            ->where('status', 'pending')
            ->where('id_karyawan', '!=', $actor->employee?->id);

        $hrPositions = config('hris.roles.hr');

        return match ($actor->role()) {
            'atasan' => $query->where('approval_stage', 'head')
                ->whereHas('employee', fn ($q) => $q->where('division_id', $actor->employee->division_id)),
            'hr' => $query->where('approval_stage', 'hr')
                ->whereHas('employee.position', fn ($q) => $q->whereNotIn(DB::raw('LOWER(name)'), $hrPositions)),
            'c_level' => $query->where('approval_stage', 'hr')
                ->whereHas('employee.position', fn ($q) => $q->whereIn(DB::raw('LOWER(name)'), $hrPositions)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function decide(User $actor, Cuti $cuti, string $decision, ?string $notes): Cuti
    {
        $cuti->loadMissing('employee.position', 'employee.user');

        if (!$this->canDecide($actor, $cuti)) {
            abort(response()->json(['message' => 'Anda tidak berhak memproses pengajuan ini pada tahap saat ini.'], 403));
        }

        $notes = $notes !== null ? trim($notes) : null;

        if ($decision === 'rejected') {
            // CUT-07: alasan penolakan wajib
            if (!$notes) {
                $this->fail('notes', 'Alasan penolakan wajib diisi.');
            }

            DB::transaction(function () use ($actor, $cuti, $notes) {
                $old = $cuti->status;
                $cuti->update([
                    'status' => 'rejected',
                    'approval_stage' => 'done',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => $notes,
                ]);
                $this->cutiService->updateCutiMaster($cuti, $old);
                AuditLogger::approval($cuti, 'rejected_by_' . $actor->role(), $actor, $old, 'rejected', $notes);
            });

            $this->sendDecision($cuti, false);
            event(new \App\Events\CutiStatusUpdated($cuti));

            return $cuti->refresh();
        }

        // approve
        if ($cuti->approval_stage === 'head') {
            DB::transaction(function () use ($actor, $cuti, $notes) {
                $cuti->update([
                    'approval_stage' => 'hr',
                    'head_approved_by' => $actor->id,
                    'head_approved_at' => now(),
                    'head_notes' => $notes,
                ]);
                AuditLogger::approval($cuti, 'approved_by_head', $actor, 'pending', 'pending', $notes);
            });

            $this->notifyApprovers($cuti->refresh());
            $this->notifyRequester($cuti, 'Pengajuan Cuti Disetujui Atasan', 'Pengajuan cuti Anda telah disetujui atasan dan menunggu persetujuan HR.');
            event(new \App\Events\CutiStatusUpdated($cuti));

            return $cuti;
        }

        // tahap HR = final
        DB::transaction(function () use ($actor, $cuti, $notes) {
            $employee = Employee::lockForUpdate()->findOrFail($cuti->id_karyawan);
            $old = $cuti->status;
            $deduct = 0;

            if ($cuti->type === Cuti::TYPE_TAHUNAN) {
                $deduct = (int) $cuti->days;
                if ($employee->sisa_cuti < $deduct) {
                    $this->fail('status', 'Sisa cuti karyawan tidak mencukupi untuk menyetujui pengajuan ini.');
                }
                $employee->update(['sisa_cuti' => $employee->sisa_cuti - $deduct]);
            }

            $cuti->update([
                'status' => 'approved',
                'approval_stage' => 'done',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
                'days_deducted' => $deduct,
            ]);

            $this->createAttendanceForLeave($cuti);
            $this->cutiService->updateCutiMaster($cuti, $old);
            AuditLogger::approval($cuti, 'approved_final', $actor, $old, 'approved', $notes);
        });

        $cuti->employee->refresh();
        $this->sendDecision($cuti, true);
        event(new \App\Events\CutiStatusUpdated($cuti));
        event(new \App\Events\LeaveBalanceUpdated(0));

        return $cuti->refresh();
    }

    // Pembatalan: pemilik boleh membatalkan pengajuan pending miliknya
    public function cancel(User $actor, Cuti $cuti): void
    {
        $isOwner = $actor->employee && $actor->employee->id === $cuti->id_karyawan;

        if (!$actor->isHr() && !($isOwner && $cuti->status === 'pending')) {
            abort(response()->json(['message' => 'Forbidden'], 403));
        }

        DB::transaction(function () use ($actor, $cuti) {
            if ($cuti->status === 'approved') {
                if ($cuti->days_deducted > 0) {
                    $employee = Employee::lockForUpdate()->findOrFail($cuti->id_karyawan);
                    $employee->update([
                        'sisa_cuti' => min(config('hris.leave.annual_quota'), $employee->sisa_cuti + $cuti->days_deducted),
                    ]);
                }
                $this->removeAttendanceForLeave($cuti);
            }

            AuditLogger::approval($cuti, 'cancelled', $actor, $cuti->status, null);
            $this->cutiService->removeCutiFromMaster($cuti);

            if ($cuti->attachment_path) {
                Storage::disk(config('hris.attendance.photo_disk'))->delete($cuti->attachment_path);
            }
            $cuti->delete();
        });

        event(new \App\Events\CutiDeleted($cuti->id, $cuti->id_karyawan));
    }

    // attendance

    protected function createAttendanceForLeave(Cuti $cuti): void
    {
        $dateString = $cuti->tanggal_mulai_cuti->toDateString();
        $endDate = $cuti->tanggal_selesai_cuti->toDateString() === $dateString ? null : $cuti->tanggal_selesai_cuti->toDateString();

        $payload = [
            'end_date' => $endDate,
            'check_in_time' => null,
            'check_out_time' => null,
            'check_in_location' => null,
            'check_out_location' => null,
            'status' => $cuti->attendanceStatus(),
            'check_in_notes' => $cuti->keterangan,
            'work_type' => null,
        ];

        $existing = Attendance::where('employee_id', $cuti->id_karyawan)->where('date', $dateString)->first();

        $existing
            ? $existing->update($payload)
            : Attendance::create($payload + ['employee_id' => $cuti->id_karyawan, 'date' => $dateString]);
    }

    protected function removeAttendanceForLeave(Cuti $cuti): void
    {
        Attendance::where('employee_id', $cuti->id_karyawan)
            ->whereBetween('date', [$cuti->tanggal_mulai_cuti->toDateString(), $cuti->tanggal_selesai_cuti->toDateString()])
            ->whereIn('status', Attendance::LEAVE_STATUSES)
            ->delete();
    }

    // notifikasi & email

    protected function leaveDetails(Cuti $cuti): array
    {
        return [
            'id' => $cuti->id,
            'employee' => $cuti->employee->name,
            'title' => $cuti->judul,
            'startDate' => $cuti->tanggal_mulai_cuti,
            'endDate' => $cuti->tanggal_selesai_cuti,
            'reason' => $cuti->keterangan,
            'type' => $cuti->type,
            'status' => $cuti->status,
            'stage' => $cuti->approval_stage,
        ];
    }

    protected function notifyUsers($users, string $title, string $message, Cuti $cuti): void
    {
        foreach ($users as $user) {
            try {
                $this->notifications->create($user->id, $title, $message, 'cuti', $this->leaveDetails($cuti), $cuti);
            } catch (\Throwable $e) {
                Log::error('Failed to send cuti notification: ' . $e->getMessage());
            }
        }
    }

    protected function notifyApprovers(Cuti $cuti): void
    {
        $cuti->loadMissing('employee.position');
        $name = $cuti->employee->name;

        if ($cuti->approval_stage === 'head') {
            $recipients = $this->heads($cuti->employee);
            $title = 'Permintaan Cuti Baru di Divisi Anda';
        } else {
            $hr = config('hris.roles.hr');
            $c = config('hris.roles.c_level');
            $recipients = User::whereHas('employee.position', fn ($q) => $q->whereIn(
                DB::raw('LOWER(name)'),
                $this->requesterIsHr($cuti) ? $c : $hr
            ))->get();
            $title = 'Permintaan Cuti Menunggu Persetujuan';
        }

        $this->notifyUsers($recipients, $title, "Permintaan cuti dari {$name} menunggu persetujuan Anda.", $cuti);
    }

    protected function notifyRequester(Cuti $cuti, string $title, string $message): void
    {
        if ($cuti->employee?->user_id) {
            $this->notifyUsers([(object) ['id' => $cuti->employee->user_id]], $title, $message, $cuti);
        }
    }

    protected function sendDecision(Cuti $cuti, bool $approved): void
    {
        $cuti->loadMissing('employee.user');
        $date = $cuti->tanggal_mulai_cuti->format('d/m/Y');

        $this->notifyRequester(
            $cuti,
            $approved ? 'Permintaan Cuti Disetujui' : 'Permintaan Cuti Ditolak',
            $approved
                ? "Permintaan cuti Anda tanggal {$date} telah disetujui."
                : "Permintaan cuti Anda tanggal {$date} ditolak dengan alasan: {$cuti->approval_notes}"
        );

        // CUT-06 / CUT-07: email otomatis
        $email = $cuti->employee?->user?->email;
        if ($email) {
            try {
                Mail::to($email)->send(new LeaveDecisionMail($cuti, $approved));
            } catch (\Throwable $e) {
                Log::error('Failed to send leave decision email: ' . $e->getMessage());
            }
        }
    }

    // cuti bersama (CUT-09)

    public function addCollectiveLeave(User $actor, string $date, string $name): CollectiveLeave
    {
        $day = Carbon::parse($date, $this->tz());
        if ($day->isWeekend()) {
            $this->fail('date', 'Cuti bersama harus jatuh pada hari kerja.');
        }

        return DB::transaction(function () use ($actor, $day, $name) {
            $leave = CollectiveLeave::create([
                'date' => $day->toDateString(),
                'name' => $name,
                'created_by' => $actor->id,
                'deducted_at' => now(),
            ]);

            Employee::where('sisa_cuti', '>', 0)->decrement('sisa_cuti');
            AuditLogger::approval($leave, 'collective_leave_added', $actor, null, null, $name);
            event(new \App\Events\LeaveBalanceUpdated(1));

            return $leave;
        });
    }

    public function removeCollectiveLeave(User $actor, CollectiveLeave $leave): void
    {
        DB::transaction(function () use ($actor, $leave) {
            if ($leave->deducted_at) {
                $quota = config('hris.leave.annual_quota');
                Employee::where('sisa_cuti', '<', $quota)->increment('sisa_cuti');
            }
            AuditLogger::approval($leave, 'collective_leave_removed', $actor, null, null, $leave->name);
            $leave->delete();
        });
    }
}
