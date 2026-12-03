<?php

namespace App\Services;

use App\Events\LoanCreated;
use App\Events\LoanDeleted;
use App\Events\LoanUpdated;
use App\Mail\LoanDecisionMail;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Repositories\LoanRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

// Modul pinjaman
class LoanService
{
    public function __construct(
        protected LoanRepository $loanRepository,
        protected NotificationService $notifications
    ) {
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    // query

    public function getAllLoans(int $perPage, ?string $search = null, ?User $viewer = null): LengthAwarePaginator
    {
        // C-level hanya melihat pinjaman yang sudah lolos HR & Finance (menunggu tanda tangan / sudah diputus).
        $scope = $viewer && $viewer->isCLevel()
            ? fn ($q) => $q->where('hr_approval', 'approved')->where('finance_approval', 'approved')
            : null;

        return $this->loanRepository->getAllPaginated($perPage, $search, $scope);
    }

    public function getLoansByUser(int $userId, int $perPage, ?string $search = null): LengthAwarePaginator
    {
        return $this->loanRepository->getByUserId($userId, $perPage, $search);
    }

    public function getLoanById($id): Loan
    {
        $loan = $this->loanRepository->find($id);
        if (!$loan) {
            throw new ModelNotFoundException("Loan with ID $id not found");
        }

        return $loan;
    }

    public function canView(User $user, Loan $loan): bool
    {
        if ($loan->user_id === $user->id) {
            return true;                       // PIN-06
        }
        if ($user->isHr() || $user->isFinance()) {
            return true;                       // PIN-07
        }

        return $user->isCLevel() && $loan->readyForCLevel();
    }

    // pengajuan

    public function submit(User $user, array $data): Loan
    {
        $employee = $user->employee;

        $loan = $this->loanRepository->create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'reason' => $data['reason'],
            'amount' => $data['amount'],
            'tenor' => $data['tenor'],
            'loan_type' => $data['loan_type'] ?? 'Pinjaman Karyawan',
            'notes' => $data['notes'] ?? null,
            // identitas diisi server dari data karyawan, bukan dari klien
            'employee_name' => $employee->name,
            'join_date' => $employee->join_date,
            'position' => $employee->position?->name ?? '-',
            'submission_date' => Carbon::now(config('hris.timezone'))->toDateString(),
            'status' => 'pending',
            'hr_approval' => 'pending',
            'finance_approval' => 'pending',
            'cco_approval' => 'pending',
            'ceo_approval' => 'pending',
            'approved_amount' => 0,
        ]);

        AuditLogger::approval($loan, 'submitted', $user, null, 'pending');
        event(new LoanCreated($loan));

        $this->notifyRole(['hr', 'finance'], $loan, 'Pengajuan Pinjaman Baru',
            "Permohonan pinjaman baru dari {$loan->employee_name} menunggu review.");

        return $loan;
    }

    /** HR/Finance dapat mengisi nominal disetujui & tanggal pencairan selama pinjaman belum diputus. */
    public function updateTerms(User $actor, Loan $loan, array $data): Loan
    {
        if ($loan->status !== 'pending') {
            $this->fail('status', 'Pinjaman yang sudah diputus tidak dapat diubah.');
        }

        if (isset($data['approved_amount']) && $data['approved_amount'] > $loan->amount) {
            $this->fail('approved_amount', 'Nominal disetujui tidak boleh melebihi nominal pengajuan.');
        }

        $loan->update(array_intersect_key($data, array_flip(['approved_amount', 'disbursement_date', 'notes'])));
        AuditLogger::approval($loan, 'terms_updated', $actor, $loan->status, $loan->status);
        event(new LoanUpdated($loan));

        return $loan->refresh();
    }

    // review

    protected function approvalColumn(User $actor): ?string
    {
        return match (true) {
            $actor->isHr() => 'hr_approval',
            $actor->isFinance() => 'finance_approval',
            $actor->isCLevel() => strtolower($actor->employee->position->name) === 'ceo' ? 'ceo_approval' : 'cco_approval',
            default => null,
        };
    }

    public function canReview(User $actor, Loan $loan): bool
    {
        $column = $this->approvalColumn($actor);

        if (!$column || $loan->status !== 'pending' || $loan->user_id === $actor->id) {
            return false; // tidak boleh review pinjaman sendiri
        }

        if ($actor->isCLevel()) {
            return $loan->readyForCLevel() && !$loan->cLevelApproved();
        }

        return $loan->{$column} === 'pending';
    }

    public function review(User $actor, Loan $loan, string $decision, ?string $notes, array $terms = []): Loan
    {
        if (!$this->canReview($actor, $loan)) {
            abort(response()->json(['message' => 'Anda tidak berhak memproses pinjaman ini pada tahap saat ini.'], 403));
        }

        $column = $this->approvalColumn($actor);
        $notes = $notes !== null ? trim($notes) : null;

        if (isset($terms['approved_amount']) && $terms['approved_amount'] > $loan->amount) {
            $this->fail('approved_amount', 'Nominal disetujui tidak boleh melebihi nominal pengajuan.');
        }

        if ($decision === 'rejected') {
            if (!$notes) {
                $this->fail('notes', 'Alasan penolakan wajib diisi.'); // PIN-05
            }

            $loan->update([$column => 'rejected', 'status' => 'rejected', 'rejection_reason' => $notes]);
            AuditLogger::approval($loan, 'rejected_by_' . $actor->role(), $actor, 'pending', 'rejected', $notes);

            $this->sendDecision($loan, false);
            event(new LoanUpdated($loan));

            return $loan->refresh();
        }

        // approve
        $loan->fill(array_intersect_key($terms, array_flip(['approved_amount', 'disbursement_date'])));
        $loan->{$column} = 'approved';

        $final = $loan->hr_approval === 'approved' && $loan->finance_approval === 'approved' && $loan->cLevelApproved();

        if ($final) {
            // PIN-04: kontrak butuh nominal & tanggal pencairan
            if (!$loan->disbursement_date) {
                $this->fail('disbursement_date', 'Tanggal pencairan wajib diisi sebelum kontrak diterbitkan.');
            }
            $this->finalize($loan, $actor);

            return $loan->refresh();
        }

        $loan->save();
        AuditLogger::approval($loan, 'approved_by_' . $actor->role(), $actor, 'pending', 'pending', $notes);
        event(new LoanUpdated($loan));

        if ($loan->readyForCLevel() && !$loan->cLevelApproved()) {
            $this->notifyRole(['c_level'], $loan, 'Pinjaman Menunggu Tanda Tangan C-level',
                "Pinjaman {$loan->employee_name} telah disetujui HR & Finance dan menunggu persetujuan Anda.");
        }

        return $loan->refresh();
    }

    protected function finalize(Loan $loan, User $actor): void
    {
        DB::transaction(function () use ($loan, $actor) {
            $approved = (float) ($loan->approved_amount > 0 ? $loan->approved_amount : $loan->amount);

            $loan->approved_amount = $approved;
            $loan->approved_installment = round($approved / $loan->tenor, 2);
            $loan->remaining_balance = $approved;
            $loan->status = 'approved';
            $loan->save();

            $this->buildSchedule($loan);
            AuditLogger::approval($loan, 'approved_final', $actor, 'pending', 'approved');
        });

        $this->sendDecision($loan->refresh(), true);
        event(new LoanUpdated($loan));
    }

    // cicilan (PIN-08, manual oleh Finance)

    public function buildSchedule(Loan $loan): void
    {
        $loan->installments()->delete();

        $start = Carbon::parse($loan->disbursement_date);
        $each = round($loan->approved_amount / $loan->tenor, 2);
        $allocated = 0.0;

        for ($i = 1; $i <= $loan->tenor; $i++) {
            $amount = $i === $loan->tenor ? round($loan->approved_amount - $allocated, 2) : $each;
            $allocated += $amount;

            LoanInstallment::create([
                'loan_id' => $loan->id,
                'sequence' => $i,
                'due_date' => $start->copy()->addMonthsNoOverflow($i)->toDateString(),
                'amount' => $amount,
            ]);
        }
    }

    public function updateInstallment(User $actor, Loan $loan, int $sequence, array $data): LoanInstallment
    {
        if ($loan->status !== 'approved') {
            $this->fail('status', 'Cicilan hanya dapat dicatat untuk pinjaman yang sudah disetujui.');
        }

        $installment = $loan->installments()->where('sequence', $sequence)->firstOrFail();

        DB::transaction(function () use ($actor, $loan, $installment, $data) {
            $payload = array_intersect_key($data, array_flip(['due_date', 'amount', 'notes']));

            if (array_key_exists('paid', $data)) {
                $payload['paid_at'] = $data['paid'] ? ($data['paid_at'] ?? now()) : null;
            }

            $installment->update($payload + ['recorded_by' => $actor->id]);

            $paid = (float) $loan->installments()->whereNotNull('paid_at')->sum('amount');
            $remaining = max(0, round($loan->approved_amount - $paid, 2));
            $nextOpen = $loan->installments()->whereNull('paid_at')->orderBy('sequence')->first();

            $loan->update([
                'remaining_balance' => $remaining,
                'current_installment' => $nextOpen?->amount ?? 0,
                'settled_at' => $remaining <= 0 ? ($loan->settled_at ?? now()) : null,
            ]);

            AuditLogger::approval($loan, 'installment_recorded', $actor, null, null, "Cicilan #{$installment->sequence}");
        });

        return $installment->refresh();
    }

    // hapus / batal

    public function delete(User $actor, Loan $loan): void
    {
        $isOwner = $loan->user_id === $actor->id;

        if (!$actor->isHr() && !($isOwner && $loan->status === 'pending')) {
            abort(response()->json(['message' => 'Forbidden'], 403));
        }

        AuditLogger::approval($loan, 'deleted', $actor, $loan->status, null);
        $this->loanRepository->delete($loan->id);
        event(new LoanDeleted($loan->id));
    }

    // notifikasi & email

    protected function details(Loan $loan): array
    {
        return [
            'id' => $loan->id,
            'employee' => $loan->employee_name,
            'position' => $loan->position,
            'title' => $loan->title,
            'amount' => $loan->amount,
            'tenor' => $loan->tenor,
            'status' => $loan->status,
        ];
    }

    protected function notifyRole(array $roles, Loan $loan, string $title, string $message): void
    {
        try {
            $users = User::whereHas('employee')->with('employee.position')->get()
                ->filter(fn (User $u) => in_array($u->role(), $roles, true) && $u->id !== $loan->user_id);

            foreach ($users as $user) {
                $this->notifications->create($user->id, $title, $message, 'loan', $this->details($loan), $loan);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send loan notifications: ' . $e->getMessage());
        }
    }

    protected function sendDecision(Loan $loan, bool $approved): void
    {
        try {
            $this->notifications->create(
                $loan->user_id,
                $approved ? 'Pengajuan Pinjaman Disetujui' : 'Pengajuan Pinjaman Ditolak',
                $approved
                    ? 'Pengajuan pinjaman Anda sebesar Rp ' . number_format($loan->approved_amount, 0, ',', '.') . ' telah disetujui. Kontrak dikirim ke email Anda.'
                    : 'Pengajuan pinjaman Anda ditolak dengan alasan: ' . ($loan->rejection_reason ?? '-'),
                'loan',
                $this->details($loan),
                $loan
            );

            // PIN-04 / PIN-05
            $email = $loan->user?->email;
            if ($email) {
                Mail::to($email)->send(new LoanDecisionMail($loan, $approved));
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send loan decision: ' . $e->getMessage());
        }
    }
}
