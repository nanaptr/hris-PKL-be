<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AttendanceService;
use App\Models\Employee;
use App\Models\Division;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class AdminAttendanceController extends Controller
{
    protected $service;
    
    public function __construct(AttendanceService $service)
    {
        $this->service = $service;
    }
    
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            $employee = $user->employee;
            $isAdmin = in_array($employee->position->name, ['HR', 'CEO', 'CMO', 'CCO', 'CTO', 'COO']);
            $isDivisionHead = !in_array($employee->position->name, ['Staff', 'HR', 'CEO', 'CMO', 'CCO', 'COO', 'CTO']);
            
            $employeeId = $request->query('employee_id');
            $divisionId = $request->query('division_id');
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');
            
            if (!$isAdmin && $isDivisionHead) {
                $divisionId = $employee->division_id;
            }
            
            if ($isAdmin) {
                $divisions = Division::all();
                $employees = Employee::when($divisionId, function($query) use ($divisionId) {
                    return $query->where('division_id', $divisionId);
                })
                ->orderBy('name', 'ASC')->get();
            } else if ($isDivisionHead) {
                $divisions = Division::where('id', $employee->division_id)->get();
                $employees = Employee::where('division_id', $employee->division_id)
                ->orderBy('name', 'ASC')->get();
            } else {
                return response()->json([
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            $attendances = $this->service->getFilteredAttendances($employeeId, $divisionId, $startDate, $endDate);
            
            return response()->json([
                'message' => 'Attendance records retrieved successfully',
                'data' => $attendances->items(),
                'divisions' => $divisions,
                'employees' => $employees,
                'pagination' => [
                    'total' => $attendances->total(),
                    'per_page' => $attendances->perPage(),
                    'current_page' => $attendances->currentPage(),
                    'last_page' => $attendances->lastPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error retrieving admin attendance records: ' . $e->getMessage());
            
            return response()->json([
                'message' => 'Failed to retrieve attendance records',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function show($id)
    {
        try {
            $user = Auth::user();
            $employee = $user->employee;
            $isAdmin = $employee->position->name === 'HR';
            $isDivisionHead = !in_array($employee->position->name, ['Staff', 'HR']);
            
            $attendance = $this->service->getAttendanceById($id);
            
            if (!$isAdmin && $isDivisionHead && $attendance->employee->division_id !== $employee->division_id) {
                return response()->json([
                    'message' => 'You are not authorized to view this attendance record'
                ], 403);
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
}