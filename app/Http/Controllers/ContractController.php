<?php

namespace App\Http\Controllers;

use App\Repositories\ContractRepository;
use App\Models\Contract;
use App\Models\Employee;
use Illuminate\Http\Request;
use App\Events\ContractCreated;
use App\Events\ContractUpdated;
use App\Events\ContractDeleted;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ContractController extends Controller
{
    protected $contractRepository;

    public function __construct(ContractRepository $contractRepository)
    {
        $this->contractRepository = $contractRepository;
    }

    public function index(Request $request)
    {
        try {
            $this->handleExpiredContracts();
            $this->showContractsNearExpiry();
            $this->hidePkwttAfterOneYear();

            $employeeId = $request->query('employee_id');
            $search = $request->query('search');
            $perPage = $request->query('per_page', 10);
            $page = $request->query('page', 1);

            $query = $this->contractRepository->getAllWithRelations($employeeId)
                ->where('is_hidden', false);

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('employee', function ($q) use ($search) {
                        $q->whereRaw('LOWER(nik) LIKE ?', ['%' . strtolower($search) . '%'])
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%' . strtolower($search) . '%']);
                    })->orWhereRaw('LOWER(contract_type) LIKE ?', ['%' . strtolower($search) . '%']);
                });
            }

            $contracts = $query->paginate($perPage, ['*'], 'page', $page);

            $contractIds = [];
            foreach ($contracts->items() as $contract) {
                $contractIds[] = $contract->id;
            }

            return response()->json([
                'data' => $contracts->items(),
                'current_page' => $contracts->currentPage(),
                'per_page' => $contracts->perPage(),
                'total' => $contracts->total(),
                'last_page' => $contracts->lastPage(),
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Gagal ambil daftar kontrak: ' . $e->getMessage()], 500);
        }
    }

    protected function hidePkwttAfterOneYear()
    {
        try {
            $oneYearAgo = Carbon::now()->subYear();
            $hiddenCount = Contract::where('contract_type', 'PKWTT')
                ->where('is_hidden', false)
                ->where('created_at', '<=', $oneYearAgo)
                ->update(['is_hidden' => true]);

            return $hiddenCount;
        } catch (\Exception $e) {
            throw $e;
        }
    }

    protected function handleExpiredContracts()
    {
        try {
            $today = Carbon::today();

            $expiredContracts = Contract::where('contract_type', 'PKWT')
                ->where('end_date', '<', $today)
                ->where('is_hidden', true)
                ->with('employee')
                ->get();

            if ($expiredContracts->isEmpty()) {
                return 0;
            }

            $processedCount = 0;
            DB::beginTransaction();

            $contractsByEmployee = $expiredContracts->groupBy('employee_id');

            foreach ($contractsByEmployee as $employeeId => $employeeContracts) {
                try {
                    $employee = Employee::find($employeeId);
                    if (!$employee) {
                        continue;
                    }

                    $hasActiveContract = Contract::where('employee_id', $employeeId)
                        ->where('end_date', '>=', $today)
                        ->where('is_hidden', false)
                        ->exists();

                    if (!$hasActiveContract) {
                        $latestExpiredContract = $employeeContracts->sortByDesc('end_date')->first();
                        $newContract = $this->createRenewalContract($employeeId, $latestExpiredContract);
                        event(new ContractCreated($newContract));
                        $processedCount++;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }

            DB::commit();

            return $processedCount;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function createRenewalContract($employeeId, $referenceContract)
    {
        try {
            $newStartDate = Carbon::parse($referenceContract->end_date)->addDay();
            $newEndDate = $newStartDate->copy()->addYear();

            $contractData = [
                'employee_id' => $employeeId,
                'start_date' => $newStartDate,
                'end_date' => $newEndDate,
                'contract_type' => 'PKWT',
                'description' => 'default contract description.',
                'is_hidden' => false
            ];

            $contract = $this->contractRepository->create($contractData);

            return $contract;
        } catch (\Exception $e) {
            throw $e;
        }
    }

    protected function showContractsNearExpiry()
    {
        try {
            $today = Carbon::today();
            $thirtyDaysFromToday = $today->copy()->addDays(30);

            $shownCount = Contract::where('contract_type', 'PKWT')
                ->where('end_date', '>=', $today)
                ->where('end_date', '<=', $thirtyDaysFromToday)
                ->where('is_hidden', true)
                ->whereNull('last_downloaded_at')
                ->update(['is_hidden' => false]);

            return $shownCount;
        } catch (\Exception $e) {
            throw $e;
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'employee_id' => 'required|exists:employees,id',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
                'contract_type' => 'required|in:PKWT,PKWTT',
                'description' => 'nullable|string',
            ]);

            if ($validated['contract_type'] === 'PKWTT') {
                $validated['end_date'] = Carbon::parse($validated['start_date'])->addYears(50);
            }

            $validated['is_hidden'] = false;

            $contract = $this->contractRepository->create($validated);
            event(new ContractCreated($contract));

            return response()->json([
                'message' => 'Kontrak berhasil dibuat',
                'contract' => $contract
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Gagal buat kontrak: ' . $e->getMessage()], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'employee_id' => 'sometimes|exists:employees,id',
                'start_date' => 'sometimes|date',
                'end_date' => 'required|date',
                'contract_type' => 'required|in:PKWT,PKWTT',
                'description' => 'nullable|string',
            ]);

            $existingContract = $this->contractRepository->findByIdWithRelations($id);
            if (!$existingContract) {
                return response()->json(['error' => 'Kontrak tidak ditemukan'], 404);
            }

            $updateData = [];
            $updateData['end_date'] = Carbon::parse($validated['end_date']);
            $updateData['contract_type'] = $validated['contract_type'];

            if (isset($validated['description'])) {
                $updateData['description'] = $validated['description'];
            }

            if (isset($validated['start_date'])) {
                $updateData['start_date'] = Carbon::parse($validated['start_date']);
            }

            if (isset($updateData['start_date']) && isset($updateData['end_date'])) {
                if ($updateData['end_date']->lte($updateData['start_date'])) {
                    return response()->json([
                        'error' => 'Tanggal selesai harus setelah tanggal mulai'
                    ], 422);
                }
            }

            $contract = $this->contractRepository->update($id, $updateData);
            $contract->load('employee');

            event(new ContractUpdated($contract));

            return response()->json([
                'message' => 'Kontrak berhasil diperbarui',
                'contract' => $contract
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Kontrak tidak ditemukan'], 404);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Gagal update kontrak: ' . $e->getMessage()], 500);
        }
    }

    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $contract = $this->contractRepository->findByIdWithRelations($id);
            if (!$contract) {
                return response()->json(['error' => 'Kontrak tidak ditemukan'], 404);
            }

            $employee = $contract->employee;
            $employeeId = $employee ? $employee->id : null;

            $deleted = $this->contractRepository->delete($id);
            if (!$deleted) {
                DB::rollBack();
                return response()->json(['error' => 'Gagal hapus kontrak'], 500);
            }

            if ($employeeId) {
                $employee = Employee::find($employeeId);
                if ($employee) {
                    if ($employee->photo && Storage::disk('public')->exists('employee/profile/' . $employee->photo)) {
                        Storage::disk('public')->delete('employee/profile/' . $employee->photo);
                    }
                    $employee->delete();
                }
            }

            DB::commit();

            event(new ContractDeleted($id, $employeeId));

            return response()->json(['message' => 'Kontrak dan data karyawan berhasil dihapus'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Gagal hapus kontrak: ' . $e->getMessage()], 500);
        }
    }

    public function hide($id)
    {
        try {
            $contract = $this->contractRepository->findByIdWithRelations($id);
            if (!$contract) {
                return response()->json(['error' => 'Kontrak tidak ditemukan'], 404);
            }

            $employee = $contract->employee;
            if (!$employee) {
                return response()->json(['error' => 'Karyawan tidak ditemukan'], 404);
            }

            $this->contractRepository->update($id, [
                'is_hidden' => true,
                'last_downloaded_at' => Carbon::now(),
            ]);

            return response()->json(['message' => 'Kontrak berhasil di-hidden'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Kontrak tidak ditemukan'], 404);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Gagal hidden kontrak: ' . $e->getMessage()], 500);
        }
    }

    public function contractExpired()
    {
        return $this->handleExpiredContracts();
    }

    protected function createNewContract($employeeId, $oldContract)
    {
        try {
            $newStartDate = Carbon::parse($oldContract->end_date)->addDay();
            $newEndDate = $newStartDate->copy()->addYear();

            $contract = $this->contractRepository->create([
                'employee_id' => $employeeId,
                'start_date' => $newStartDate,
                'end_date' => $newEndDate,
                'contract_type' => 'PKWT',
                'description' => 'Auto-renewed PKWT contract after expiration',
                'is_hidden' => false
            ]);

            return $contract;
        } catch (\Exception $e) {
            throw $e;
        }
    }
}
