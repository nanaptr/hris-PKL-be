<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Cuti;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Notification;
use App\Services\LeaveService;
use App\Support\AccessScope;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** GEN-02: dashboard ringkasan yang berbeda untuk tiap role. */
class DashboardController extends Controller
{
    public function show(Request $request, LeaveService $leave)
    {
        $user = $request->user();
        $employee = $user->employee;
        $role = $user->role();
        $now = Carbon::now(config('hris.timezone'));
        $monthRange = [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()];

        $mine = fn () => Attendance::where('employee_id', $employee->id)->whereBetween('date', $monthRange);
        $today = Attendance::where('employee_id', $employee->id)->whereDate('date', $now->toDateString())->first();

        $data = [
            'role' => $role,
            'personal' => [
                'attendance_today' => [
                    'status' => $today?->status ?? 'not_checked_in',
                    'check_in_time' => $today?->check_in_time,
                    'check_out_time' => $today?->check_out_time,
                ],
                'late_this_month' => $mine()->where('is_late', true)->count(),
                'early_leave_this_month' => $mine()->where('is_early_leave', true)->count(),
                'warning_threshold' => config('hris.attendance.warning_threshold'),
                'leave_balance' => (int) $employee->sisa_cuti,
                'leave_balance_available' => $leave->availableBalance($employee),
                'leave_expiry_warning' => $now->month === 12 && $employee->sisa_cuti > 0,
                'my_pending_leave' => Cuti::where('id_karyawan', $employee->id)->where('status', 'pending')->count(),
                'my_active_loans' => Loan::where('user_id', $user->id)->where('status', 'approved')->whereNull('settled_at')->count(),
                'my_pending_loans' => Loan::where('user_id', $user->id)->where('status', 'pending')->count(),
                'unread_notifications' => Notification::where('user_id', $user->id)->where('read', false)->count(),
            ],
        ];

        if (in_array($role, ['atasan', 'hr', 'c_level'], true)) {
            $data['approvals']['leave_awaiting_my_action'] = $leave->awaitingActor($user)->count();
        }

        if (in_array($role, ['atasan', 'hr'], true)) {
            $ids = AccessScope::employeeIds($user);
            $team = fn () => Attendance::whereDate('date', $now->toDateString())
                ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids));

            $data['team'] = [
                'scope' => $role === 'hr' ? 'company' : 'division',
                'employees' => $ids === null ? Employee::count() : count($ids),
                'present_today' => $team()->whereNotNull('check_in_time')->count(),
                'late_today' => $team()->where('is_late', true)->count(),
                'on_leave_today' => $team()->whereIn('status', Attendance::LEAVE_STATUSES)->count(),
            ];
        }

        $pendingLoans = fn () => Loan::where('status', 'pending');

        if ($role === 'hr') {
            $data['approvals']['loans_awaiting_hr'] = $pendingLoans()->where('hr_approval', 'pending')->where('user_id', '!=', $user->id)->count();
            $data['approvals']['collective_leaves_this_year'] = \App\Models\CollectiveLeave::whereYear('date', $now->year)->count();
        }

        if ($role === 'finance') {
            $data['approvals']['loans_awaiting_finance'] = $pendingLoans()->where('finance_approval', 'pending')->where('user_id', '!=', $user->id)->count();
            $data['loans'] = [
                'active' => Loan::where('status', 'approved')->whereNull('settled_at')->count(),
                'installments_due_this_month' => LoanInstallment::whereNull('paid_at')->whereBetween('due_date', $monthRange)->count(),
                'installments_overdue' => LoanInstallment::whereNull('paid_at')->where('due_date', '<', $now->toDateString())->count(),
            ];
        }

        if ($role === 'c_level') {
            $data['approvals']['loans_awaiting_signature'] = $pendingLoans()
                ->where('hr_approval', 'approved')->where('finance_approval', 'approved')
                ->where('ceo_approval', 'pending')->where('cco_approval', 'pending')->count();
        }

        return response()->json(['message' => 'Dashboard retrieved successfully', 'data' => $data]);
    }
}
