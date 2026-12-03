<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\ActivityLogger;
use App\Services\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LoanController extends Controller
{
    public function __construct(protected LoanService $loanService)
    {
    }

    protected function page($paginator, int $perPage): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $paginator->items(),
            'current_page' => $paginator->currentPage(),
            'per_page' => $perPage,
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    protected function authorizedLoan($id, Request $request): Loan
    {
        $loan = $this->loanService->getLoanById($id);

        if (!$this->loanService->canView($request->user(), $loan)) {
            abort(response()->json(['status' => 'error', 'message' => 'Forbidden'], 403));
        }

        return $loan;
    }

    /** PIN-07: HR/Finance memantau seluruh pengajuan & pinjaman aktif (C-level: hanya yang menunggu tanda tangan). */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('perPage', 10)));
        $loans = $this->loanService->getAllLoans($perPage, $request->query('search'), $request->user());

        ActivityLogger::readMany('loans', collect($loans->items())->pluck('id')->all());

        return $this->page($loans, $perPage);
    }

    /** PIN-06: status & riwayat pinjaman milik sendiri. */
    public function indexByKaryawan(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('perPage', 10)));
        $loans = $this->loanService->getLoansByUser($request->user()->id, $perPage, $request->query('search'));

        return $this->page($loans, $perPage);
    }

    /** PIN-01: judul, alasan, nominal, tenor (1 s/d batas tenor karyawan, lihat LoanTenor). Identitas & status diisi server. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'reason' => 'required|string|max:1000',
            'amount' => 'required|numeric|min:1|max:99999999999.99',
            'tenor' => ['required', 'integer', function ($attr, $value, $fail) use ($request) {
                if ($msg = \App\Support\LoanTenor::violation($value, \App\Support\LoanTenor::limitFor($request->user()->employee))) {
                    $fail($msg);
                }
            }],
            'loan_type' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        $loan = $this->loanService->submit($request->user(), $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Loan created successfully',
            'data' => $loan,
        ], 201);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $loan = $this->authorizedLoan($id, $request);
        ActivityLogger::read($loan);

        return response()->json([
            'status' => 'success',
            'data' => $loan->load('installments'),
            'permissions' => ['can_review' => $this->loanService->canReview($request->user(), $loan)],
        ]);
    }

    // PIN-03/04/05: review oleh HR, Finance, lalu C-level
    public function review(Request $request, $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'notes' => 'nullable|string|max:1000',
            'approved_amount' => 'nullable|numeric|min:1|max:99999999999.99',
            'disbursement_date' => 'nullable|date|after_or_equal:today',
        ]);

        $loan = $this->loanService->getLoanById($id);
        $loan = $this->loanService->review(
            $request->user(),
            $loan,
            $data['decision'],
            $data['notes'] ?? null,
            array_filter(['approved_amount' => $data['approved_amount'] ?? null, 'disbursement_date' => $data['disbursement_date'] ?? null], fn ($v) => $v !== null)
        );

        return response()->json(['status' => 'success', 'message' => 'Loan reviewed successfully', 'data' => $loan]);
    }

    /** HR/Finance mengisi nominal disetujui & tanggal pencairan sebelum keputusan akhir. */
    public function update(Request $request, $id): JsonResponse
    {
        $data = $request->validate([
            'approved_amount' => 'sometimes|numeric|min:1|max:99999999999.99',
            'disbursement_date' => 'sometimes|date|after_or_equal:today',
            'notes' => 'sometimes|nullable|string|max:1000',
        ]);

        $loan = $this->loanService->updateTerms($request->user(), $this->loanService->getLoanById($id), $data);

        return response()->json(['status' => 'success', 'message' => 'Loan updated successfully', 'data' => $loan]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $this->loanService->delete($request->user(), $this->loanService->getLoanById($id));

        return response()->json(['status' => 'success', 'message' => 'Loan deleted successfully']);
    }

    /** PIN-09: informasi benefit pinjaman untuk sosialisasi ke seluruh karyawan. */
    public function benefitInfo(Request $request): JsonResponse
    {
        $limit = \App\Support\LoanTenor::limitFor($request->user()->employee);

        return response()->json([
            'status' => 'success',
            'data' => config('hris.loan.benefit_info') + ['tenors' => $limit['max'] > 0 ? range(1, $limit['max']) : []],
        ]);
    }

    /** Batas tenor pinjaman karyawan yang login (maks. tenor di Pengaturan, dibatasi sisa kontrak PKWT). */
    public function tenorLimit(Request $request): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => \App\Support\LoanTenor::limitFor($request->user()->employee)]);
    }

    public function installments(Request $request, $id): JsonResponse
    {
        $loan = $this->authorizedLoan($id, $request);

        return response()->json([
            'status' => 'success',
            'data' => [
                'loan_id' => $loan->id,
                'approved_amount' => $loan->approved_amount,
                'remaining_balance' => $loan->remaining_balance,
                'settled_at' => $loan->settled_at,
                'installments' => $loan->installments,
            ],
        ]);
    }

    /** PIN-08: Finance mencatat jadwal cicilan & sisa pinjaman secara manual. */
    public function updateInstallment(Request $request, $id, int $sequence): JsonResponse
    {
        $data = $request->validate([
            'paid' => 'sometimes|boolean',
            'paid_at' => 'sometimes|nullable|date',
            'due_date' => 'sometimes|date',
            'amount' => 'sometimes|numeric|min:0.01|max:99999999999.99',
            'notes' => 'sometimes|nullable|string|max:500',
        ]);

        $loan = $this->loanService->getLoanById($id);
        $installment = $this->loanService->updateInstallment($request->user(), $loan, $sequence, $data);

        return response()->json([
            'status' => 'success',
            'message' => 'Installment updated successfully',
            'data' => $installment,
            'remaining_balance' => $loan->refresh()->remaining_balance,
        ]);
    }
}
