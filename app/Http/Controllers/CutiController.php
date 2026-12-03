<?php

namespace App\Http\Controllers;

use App\Models\Cuti;
use App\Services\CutiService;
use App\Services\LeaveService;
use App\Support\AccessScope;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CutiController extends Controller
{
    public function __construct(
        protected CutiService $cutiService,
        protected LeaveService $leaveService
    ) {
    }

    /** Pola error seragam: validasi -> 422, response abort() diteruskan, sisanya -> 500. */
    protected function run(callable $callback, string $failMessage)
    {
        try {
            return $callback();
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Leave request not found'], 404);
        } catch (\Exception $e) {
            Log::error($failMessage . ': ' . $e->getMessage());

            return response()->json(['message' => $failMessage, 'error' => $e->getMessage()], 500);
        }
    }

    protected function paginated($list, string $message)
    {
        return response()->json([
            'message' => $message,
            'data' => $list['data'],
            'pagination' => [
                'total' => $list['total'],
                'per_page' => $list['per_page'],
                'current_page' => $list['current_page'],
                'last_page' => $list['last_page'],
            ],
        ], 200);
    }

    protected function validatePaging(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'per_page' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1',
        ]);

        return $validator->fails()
            ? response()->json(['message' => 'Validation failed', 'errors' => $validator->errors()], 422)
            : null;
    }

    /** Cuti milik sendiri, atau milik karyawan dalam scope user (atasan: divisi, HR: semua). */
    protected function findAuthorized($id, bool $ownOnly = false): Cuti
    {
        $cuti = Cuti::with(['employee', 'employee.position', 'employee.division', 'approver', 'headApprover'])->findOrFail($id);
        $user = auth()->user();
        $isOwner = $user->employee && $user->employee->id === $cuti->id_karyawan;

        $allowed = $ownOnly ? $isOwner : ($isOwner || AccessScope::canViewEmployee($user, $cuti->id_karyawan));
        if (!$allowed) {
            abort(response()->json(['message' => 'Forbidden'], 403));
        }

        return $cuti;
    }

    public function index(Request $request)
    {
        return $this->run(function () use ($request) {
            if ($invalid = $this->validatePaging($request)) {
                return $invalid;
            }

            return $this->paginated($this->cutiService->getAllCuti($request->query('status')), 'Leave requests retrieved successfully');
        }, 'Failed to retrieve leave requests');
    }

    public function getAllByDivision(Request $request, $divisionId, $userId)
    {
        return $this->run(function () use ($request, $divisionId, $userId) {
            $user = $request->user();

            // GEN-07: userId di URL tidak dipercaya; harus milik user yang login.
            if ((int) $userId !== $user->id || !in_array($user->role(), ['atasan', 'hr', 'c_level'], true)) {
                return response()->json(['message' => 'Forbidden'], 403);
            }

            if ($invalid = $this->validatePaging($request)) {
                return $invalid;
            }

            return $this->paginated(
                $this->cutiService->getByDivision($divisionId, $user->id, $request->query('status')),
                'Leave requests retrieved successfully'
            );
        }, 'Failed to retrieve leave requests');
    }

    /** CUT-16/17: rekap cuti (tahunan, sakit, melahirkan). Atasan = divisi sendiri, HR = seluruh. */
    public function reportCuti(Request $request)
    {
        return $this->run(function () use ($request) {
            $filters = $request->only(['month', 'start_date', 'end_date', 'division_id', 'employee_id', 'status', 'type']);
            $query = $this->cutiService->reportQuery($filters, $request->user());

            $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
            $cutiList = (clone $query)->paginate($perPage);

            return response()->json([
                'message' => 'Cuti report retrieved successfully',
                'data' => $cutiList->items(),
                'pagination' => [
                    'total' => $cutiList->total(),
                    'per_page' => $cutiList->perPage(),
                    'current_page' => $cutiList->currentPage(),
                    'last_page' => $cutiList->lastPage(),
                ],
                'summary' => [
                    'total_cuti' => (clone $query)->count(),
                    'approved_cuti' => (clone $query)->where('status', 'approved')->count(),
                    'pending_cuti' => (clone $query)->where('status', 'pending')->count(),
                    'rejected_cuti' => (clone $query)->where('status', 'rejected')->count(),
                    'by_type' => [
                        'tahunan' => (clone $query)->where('type', 'tahunan')->count(),
                        'sakit' => (clone $query)->where('type', 'sakit')->count(),
                        'melahirkan' => (clone $query)->where('type', 'melahirkan')->count(),
                    ],
                ],
            ], 200);
        }, 'Failed to retrieve cuti report');
    }

    /** CUT-18: export CSV (Atasan: divisi sendiri, HR: semua; Karyawan/Finance ditolak di route). */
    public function exportCutiReport(Request $request)
    {
        return $this->run(function () use ($request) {
            $filters = $request->only(['month', 'start_date', 'end_date', 'division_id', 'employee_id', 'status', 'type']);
            $records = $this->cutiService->reportQuery($filters, $request->user())->get();

            $rows = $records->map(fn ($c) => [
                $c->employee?->name,
                $c->employee?->division?->name,
                $c->employee?->position?->name,
                $c->judul,
                $c->type,
                $c->tanggal_mulai_cuti->toDateString(),
                $c->tanggal_selesai_cuti->toDateString(),
                $c->days,
                $c->status,
                $c->keterangan,
                $c->approval_notes,
            ]);

            return Csv::download(
                'rekap_cuti_' . now()->format('Ymd_His') . '.csv',
                ['Nama', 'Divisi', 'Posisi', 'Judul', 'Jenis', 'Mulai', 'Selesai', 'Hari Kerja', 'Status', 'Keterangan', 'Catatan Approval'],
                $rows
            );
        }, 'Export failed');
    }

    /** Cuti milik sendiri + saldo (CUT-08) + warning Desember (CUT-12). */
    public function getAllById(Request $request)
    {
        return $this->run(function () use ($request) {
            if ($invalid = $this->validatePaging($request)) {
                return $invalid;
            }

            $employee = $request->user()->employee;
            $cutiList = $this->cutiService->getById($request->query('status'));
            $sisaCuti = (int) $employee->sisa_cuti;
            $december = Carbon::now(config('hris.timezone'))->month === 12 && $sisaCuti > 0;

            return response()->json([
                'message' => 'Leave requests retrieved successfully',
                'data' => [
                    'cuti' => $cutiList['data'],
                    'sisa_cuti' => $sisaCuti,
                    'sisa_cuti_tersedia' => $this->leaveService->availableBalance($employee),
                    'warning' => $december
                        ? "Sisa cuti tahunan Anda {$sisaCuti} hari akan hangus pada pergantian tahun. Segera gunakan sebelum 31 Desember."
                        : null,
                ],
                'pagination' => [
                    'total' => $cutiList['total'],
                    'per_page' => $cutiList['per_page'],
                    'current_page' => $cutiList['current_page'],
                    'last_page' => $cutiList['last_page'],
                ],
            ], 200);
        }, 'Failed to retrieve leave requests');
    }

    public function getByEmployeeId(Request $request, $employeeId)
    {
        return $this->run(function () use ($request, $employeeId) {
            if (!AccessScope::canViewEmployee($request->user(), $employeeId)) {
                return response()->json(['message' => 'Forbidden'], 403);
            }

            if ($invalid = $this->validatePaging($request)) {
                return $invalid;
            }

            $paginator = Cuti::with(['employee', 'approver', 'employee.position'])
                ->where('id_karyawan', $employeeId)
                ->orderBy('tanggal_mulai_cuti', 'desc')
                ->paginate(10);

            return response()->json([
                'message' => 'Employee leave requests retrieved successfully',
                'data' => $paginator->items(),
                'pagination' => [
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                ],
            ], 200);
        }, 'Failed to retrieve employee leave requests');
    }

    // Klien lama mengirim type=cuti dan tanggal_cuti[0..1]
    protected function normalize(Request $request): void
    {
        if ($request->input('type') === 'cuti') {
            $request->merge(['type' => Cuti::TYPE_TAHUNAN]);
        }

        $range = $request->input('tanggal_cuti');
        if (is_array($range) && !empty($range[0])) {
            $request->merge([
                'tanggal_mulai_cuti' => $request->input('tanggal_mulai_cuti', $range[0]),
                'tanggal_selesai_cuti' => $request->input('tanggal_selesai_cuti', $range[1] ?? $range[0]),
            ]);
        }
    }

    public function store(Request $request)
    {
        return $this->run(function () use ($request) {
            $this->normalize($request);

            // id_karyawan & status dari klien diabaikan: pemohon = user login, status selalu pending (GEN-07).
            $data = $request->validate([
                'judul' => 'required|string|max:150',                                   // CUT-01
                'keterangan' => 'required|string|max:1000',
                'type' => 'required|in:' . implode(',', Cuti::TYPES),
                'tanggal_mulai_cuti' => 'required|date',
                'tanggal_selesai_cuti' => 'required|date|after_or_equal:tanggal_mulai_cuti',
                'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',        // CUT-13
            ]);

            $cuti = $this->leaveService->submit($request->user(), $data, $request->file('attachment'));

            return response()->json([
                'message' => 'Leave request created successfully',
                'data' => $cuti->load('employee'),
            ], 201);
        }, 'Failed to store leave request');
    }

    public function show(string $id)
    {
        return $this->run(function () use ($id) {
            return response()->json([
                'message' => 'Leave request retrieved successfully',
                'data' => $this->findAuthorized($id),
            ], 200);
        }, 'Failed to retrieve leave request');
    }

    public function update(Request $request, string $id)
    {
        return $this->run(function () use ($request, $id) {
            $cuti = $this->findAuthorized($id, ownOnly: true);
            $this->normalize($request);

            $data = $request->validate([
                'judul' => 'sometimes|string|max:150',
                'keterangan' => 'sometimes|string|max:1000',
                'type' => 'sometimes|in:' . implode(',', Cuti::TYPES),
                'tanggal_mulai_cuti' => 'sometimes|date',
                'tanggal_selesai_cuti' => 'sometimes|date',
                'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            ]);

            $cuti = $this->leaveService->updatePending($request->user(), $cuti, $data, $request->file('attachment'));

            return response()->json(['message' => 'Leave request updated successfully', 'data' => $cuti], 200);
        }, 'Failed to update leave request');
    }

    public function destroy(string $id)
    {
        return $this->run(function () use ($id) {
            $cuti = Cuti::with('employee')->findOrFail($id);
            $this->leaveService->cancel(auth()->user(), $cuti);

            return response()->json(['message' => 'Leave request deleted successfully'], 200);
        }, 'Failed to delete leave request');
    }

    /** CUT-13: surat dokter/RS hanya untuk pemilik, atasan divisi, dan HR. */
    public function attachment(string $id)
    {
        return $this->run(function () use ($id) {
            $cuti = $this->findAuthorized($id);
            $disk = Storage::disk(config('hris.attendance.photo_disk'));

            if (!$cuti->attachment_path || !$disk->exists($cuti->attachment_path)) {
                return response()->json(['message' => 'Attachment not found'], 404);
            }

            return $disk->response($cuti->attachment_path);
        }, 'Failed to retrieve attachment');
    }

    /** CUT-04: template email pengajuan cuti mendadak/darurat, diisi data pemohon. */
    public function emailTemplate(Request $request)
    {
        $employee = $request->user()->employee;
        // Tujuan: HR_EMAIL di .env bila diisi; selain itu email semua akun HR yang terdaftar di database
        $to = config('hris.leave.emergency_email') ?: \App\Models\User::with('employee.position')->get()
            ->filter(fn ($u) => $u->isHr())->pluck('email')->filter()->implode(', ');
        $to = $to !== '' ? $to : '(email HR)';
        $company = \App\Support\AppSettings::all()['companyName'] ?? '';
        $name = $employee?->name ?? '...';
        $division = $employee?->division?->name ?? '...';

        $body = <<<TXT
Kepada: {$to}
Subjek: [Cuti Mendadak] {$name} - (tanggal cuti)

Yth. Tim HR {$company},

Saya yang bertanda tangan di bawah ini:
Nama     : {$name}
Divisi   : {$division}

mengajukan cuti mendadak/darurat dengan rincian:
Tanggal cuti   : (dd/mm/yyyy) s.d. (dd/mm/yyyy)
Jumlah hari    : (jumlah hari kerja)
Alasan         : (jelaskan alasan, mis. orang tua sakit / keperluan pulang kampung mendadak)
Kontak darurat : (nomor yang dapat dihubungi)

Atasan langsung telah/belum (pilih salah satu) saya informasikan.

Demikian permohonan ini saya sampaikan. Terima kasih.

Hormat saya,
{$name}
TXT;

        return response()->streamDownload(
            fn () => print($body),
            'template-pengajuan-cuti-mendadak.txt',
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }
}
