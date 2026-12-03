<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\CutiService;
use Illuminate\Support\Facades\Validator;
use App\Models\Cuti;
use App\Models\CutiMaster;
use Illuminate\Support\Facades\Log;

class AdminCutiController extends Controller
{
    protected $cutiService;

    public function __construct(CutiService $cutiService)
    {
        $this->cutiService = $cutiService;
    }

    public function index(Request $request)
    {
        try {
            $perPage = $request->query('per_page', 10);
            $page = $request->query('page', 1);
            $status = $request->query('status');

            $validator = Validator::make($request->query(), [
                'per_page' => 'sometimes|integer|min:1|max:100',
                'page' => 'sometimes|integer|min:1',
                'status' => 'sometimes|in:pending,approved,rejected',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $cutiList = $this->cutiService->getAllCutiForAdmin($perPage, $page, $status);

            return response()->json([
                'message' => 'Leave requests retrieved successfully',
                'data' => $cutiList['data'],
                'pagination' => [
                    'total' => $cutiList['total'],
                    'per_page' => $cutiList['per_page'],
                    'current_page' => $cutiList['current_page'],
                    'last_page' => $cutiList['last_page'],
                ]
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving leave requests: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve leave requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function getMasterData(Request $request)
    {
        try {
            $perPage = $request->query('per_page', 10);
            $page = $request->query('page', 1);

            $validator = Validator::make($request->query(), [
                'per_page' => 'sometimes|integer|min:1|max:100',
                'page' => 'sometimes|integer|min:1',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $this->cutiService->getAllCutiMasters($perPage, $page);

            return response()->json([
                'message' => 'Cuti master data retrieved successfully',
                'data' => $data['data'],
                'current_page' => $data['current_page'],
                'per_page' => $data['per_page'],
                'total' => $data['total']
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving cuti master data: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve cuti master data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getFilteredMasterData(Request $request)
    {
        try {
            $perPage = $request->query('per_page', 10);
            $page = $request->query('page', 1);
            $divisionId = $request->query('division_id');
            $employeeId = $request->query('employee_id');
            $status = $request->query('status');
            $type = $request->query('type');
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');

            $validator = Validator::make($request->query(), [
                'per_page' => 'sometimes|integer|min:1|max:100',
                'page' => 'sometimes|integer|min:1',
                'division_id' => 'sometimes|exists:divisions,id',
                'employee_id' => 'sometimes|exists:employees,id',
                'status' => 'sometimes|in:pending,approved,rejected',
                'type' => 'sometimes|in:tahunan,sakit,melahirkan',
                'start_date' => 'sometimes|date',
                'end_date' => 'sometimes|date|after_or_equal:start_date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $this->cutiService->getAllCutiMastersFiltered($perPage, $page, [
                'division_id' => $divisionId,
                'employee_id' => $employeeId,
                'status' => $status,
                'type' => $type,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            return response()->json([
                'message' => 'Cuti master data retrieved successfully',
                'data' => $data['data'],
                'current_page' => $data['current_page'],
                'per_page' => $data['per_page'],
                'total' => $data['total']
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving cuti master data: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve cuti master data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getCutiByEmployeeFiltered(Request $request, $employeeId)
    {
        try {
            if (!\App\Support\AccessScope::canViewEmployee($request->user(), $employeeId)) {
                return response()->json(['message' => 'Forbidden'], 403);
            }
            $validator = Validator::make($request->query(), [
                'per_page' => 'sometimes|integer|min:1|max:100',
                'page' => 'sometimes|integer|min:1',
                'status' => 'sometimes|in:pending,approved,rejected',
                'type' => 'sometimes|in:tahunan,sakit,melahirkan',
                'start_date' => 'sometimes|date',
                'end_date' => 'sometimes|date|after_or_equal:start_date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $perPage = $request->query('per_page', 5);
            $page = $request->query('page', 1);
            $filters = [
                'status' => $request->query('status'),
                'type' => $request->query('type'),
                'start_date' => $request->query('start_date'),
                'end_date' => $request->query('end_date'),
            ];

            $result = $this->cutiService->getCutiByEmployeeWithFilters($employeeId, $page, $perPage, $filters);

            return response()->json([
                'message' => 'Employee cuti data retrieved successfully',
                'data' => $result['data'],
                'pagination' => $result['pagination']
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving employee cuti data: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve employee cuti data',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function getMasterByDivision(Request $request, $divisionId, $userId)
    {
        try {
            // GEN-07: userId di URL tidak dipercaya
            if ((int) $userId !== $request->user()->id) {
                return response()->json(['message' => 'Forbidden'], 403);
            }
            $perPage = $request->query('per_page', 10);
            $data = $this->cutiService->getCutiMasterByDivision($divisionId, $userId, $perPage);

            if ($data->isEmpty()) {
                return response()->json([
                    'message' => 'No cuti master data found for this division',
                    'data' => [],
                    'current_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0
                ], 200);
            }

            return response()->json([
                'message' => 'Cuti master data retrieved successfully',
                'data' => $data->items(),
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total()
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving cuti master data by division: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve cuti master data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getMasterByEmployee($employeeId)
    {
        try {
            if (!\App\Support\AccessScope::canViewEmployee(auth()->user(), $employeeId)) {
                return response()->json(['message' => 'Forbidden'], 403);
            }
            $cutiMaster = CutiMaster::with(['employee', 'employee.position'])
                ->where('employee_id', $employeeId)
                ->first();

            if (!$cutiMaster) {
                return response()->json([
                    'message' => 'No cuti master found for this employee',
                    'data' => null
                ], 200);
            }

            return response()->json([
                'message' => 'Cuti master retrieved successfully',
                'data' => $cutiMaster
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving cuti master by employee: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve cuti master',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // Get stats for dashboard
    public function getStats()
    {
        try {
            $stats = $this->cutiService->getCutiStats();
            return response()->json([
                'message' => 'Leave request stats retrieved successfully',
                'data' => $stats
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving leave request stats: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve leave request stats',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // CUT-05: approval berjenjang atasan (Head Division/PM) -> HR
    public function processApproval(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:approved,rejected',
            'notes' => 'sometimes|nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $cuti = Cuti::with(['employee.position', 'employee.user'])->findOrFail($id);
            $result = app(\App\Services\LeaveService::class)->decide($request->user(), $cuti, $request->status, $request->notes);

            return response()->json([
                'message' => 'Leave request ' . $request->status . ' successfully',
                'data' => $result->load(['employee', 'approver', 'headApprover'])
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Leave request not found'], 404);
        } catch (\Exception $e) {
            Log::error('Error processing leave request approval: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to process leave request approval',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /** Antrian pengajuan yang menunggu aksi user saat ini. */
    public function queue(Request $request)
    {
        $list = app(\App\Services\LeaveService::class)->awaitingActor($request->user())
            ->orderBy('created_at')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 10))));

        return response()->json([
            'message' => 'Pending approvals retrieved successfully',
            'data' => $list->items(),
            'pagination' => [
                'total' => $list->total(),
                'per_page' => $list->perPage(),
                'current_page' => $list->currentPage(),
                'last_page' => $list->lastPage(),
            ],
        ]);
    }
}
