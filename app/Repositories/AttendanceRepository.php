<?php

namespace App\Repositories;

use App\Events\AttendanceCreated;
use App\Events\AttendanceUpdated;
use App\Models\Attendance;
use Illuminate\Support\Facades\Log;
use Exception;
use Carbon\Carbon;

class AttendanceRepository
{
    // GEN-07: batasi data sesuai role
    protected function applyScope($query, $employeeId, $ownEmployeeId, bool $isHr): void
    {
        $ids = \App\Support\AccessScope::employeeIds(auth()->user());

        if ($employeeId) {
            if ($ids !== null && !in_array((int) $employeeId, $ids, true)) {
                $query->whereRaw('1 = 0');

                return;
            }
            $query->where('employee_id', $employeeId);

            return;
        }

        if ($ids !== null) {
            $query->whereIn('employee_id', $ids);
        } elseif ($isHr) {
            $query->where('employee_id', '!=', $ownEmployeeId);
        }
    }

    public function getAll($employeeId = null, $startDate = null, $endDate = null, $allData = null)
    {   
        $idKaryawan = auth()->user()->employee->id;
        $isHr = auth()->user()->employee->position->name === 'HR';
        $query = Attendance::with('employee')->orderBy('date', 'desc');
        $today = now()->toDateString();

        $this->applyScope($query, $employeeId, $idKaryawan, $isHr);

        if ($allData && $allData == 'true') {
            return $query->paginate(15);
        } elseif (!$startDate && !$endDate) {
            $query->where(function ($q) use ($today) {
                $q->where('date', $today)
                    ->orWhere(function ($leaveQuery) use ($today) {
                        $leaveQuery->whereIn('status', Attendance::LEAVE_STATUSES)
                            ->where(function ($dateRange) use ($today) {
                                $dateRange->where('date', '<=', $today)
                                    ->where('end_date', '>=', $today)
                                    ->orWhere(function ($singleDay) use ($today) {
                                        $singleDay->where('date', $today)
                                            ->whereNull('end_date');
                                    });
                            });
                    });
            });
        } elseif ($startDate && $endDate) {
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('date', [$startDate, $endDate])
                    ->orWhere(function ($leaveQuery) use ($startDate, $endDate) {
                        $leaveQuery->whereNotNull('end_date')
                            ->where(function ($overlap) use ($startDate, $endDate) {
                                $overlap->where('date', '<=', $endDate)
                                    ->where('end_date', '>=', $startDate);
                            });
                    });
            });
        } elseif ($startDate) {
            $query->where(function ($q) use ($startDate) {
                $q->where('date', '>=', $startDate)
                    ->orWhere('end_date', '>=', $startDate);
            });
        } elseif ($endDate) {
            $query->where(function ($q) use ($endDate) {
                $q->where('date', '<=', $endDate)
                    ->orWhere('date', '<=', $endDate);
            });
        }

        return $query->paginate(15);
    }

    protected function scopeByUser($query, string $column): void
    {
        $user = auth()->user();
        if ($user) {
            \App\Support\AccessScope::apply($query, $user, $column);
        }
    }

    public function getAttendanceHistory($employeeId = null, $startDate = null, $endDate = null)
    {
        $idKaryawan = auth()->user()->employee->id;
        $isHr = auth()->user()->employee->position->name === 'HR';
        $query = Attendance::with('employee')->orderBy('date', 'desc');
        $today = now()->toDateString();

        $this->applyScope($query, $employeeId, $idKaryawan, $isHr);

        if (!$startDate && !$endDate) {
            $query->where(function ($q) use ($today) {
                $q->where('date', $today)
                    ->orWhere(function ($leaveQuery) use ($today) {
                        $leaveQuery->whereIn('status', Attendance::LEAVE_STATUSES)
                            ->where(function ($dateRange) use ($today) {
                                $dateRange->where('date', '<=', $today)
                                    ->where('end_date', '>=', $today)
                                    ->orWhere(function ($singleDay) use ($today) {
                                        $singleDay->where('date', $today)
                                            ->whereNull('end_date');
                                    });
                            });
                    });
            });
        } elseif ($startDate && $endDate) {
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('date', [$startDate, $endDate])
                    ->orWhere(function ($leaveQuery) use ($startDate, $endDate) {
                        $leaveQuery->whereNotNull('end_date')
                            ->where(function ($overlap) use ($startDate, $endDate) {
                                $overlap->where('date', '<=', $endDate)
                                    ->where('end_date', '>=', $startDate);
                            });
                    });
            });
        } elseif ($startDate) {
            $query->where(function ($q) use ($startDate) {
                $q->where('date', '>=', $startDate)
                    ->orWhere('end_date', '>=', $startDate);
            });
        } elseif ($endDate) {
            $query->where(function ($q) use ($endDate) {
                $q->where('date', '<=', $endDate)
                    ->orWhere('date', '<=', $endDate);
            });
        }

        return $query->get();
    }

    public function findById($id)
    {
        return Attendance::with('employee')->findOrFail($id);
    }

    public function getStatusAttendance($employeeId)
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $attendanceRecord = Attendance::where('employee_id', $employeeId)
            ->where('date', $today)
            ->first();

        if ($attendanceRecord) {
            return $attendanceRecord;
        }

        $leaveRecord = Attendance::where('employee_id', $employeeId)
            ->whereIn('status', Attendance::LEAVE_STATUSES)
            ->where(function ($query) use ($today) {
                $query->where(function ($q) use ($today) {
                    $q->where('date', '<=', $today)
                        ->where('end_date', '>=', $today);
                })->orWhere(function ($q) use ($today) {
                    $q->where('date', $today)
                        ->whereNull('end_date');
                });
            })
            ->orderBy('date', 'desc')
            ->first();

        return $leaveRecord;
    }

    public function create(array $data)
    {
        try {
            $attendance = Attendance::create($data);
            // Broadcast event
            event(new AttendanceCreated($attendance));
            return $attendance;
        } catch (Exception $e) {
            Log::error("Error creating attendance record: " . $e->getMessage());
            throw $e;
        }
    }

    public function update($id, array $data)
    {
        // dd($data['tanggal_checkout']);

        if (isset($data['tanggal_absensi']) && isset($data['employee_id'])) {
            $date = $data['tanggal_absensi'];
            
            $attendance = Attendance::where('employee_id', $data['employee_id'])
                ->where('date', $date)
                ->whereNotNull('check_in_time')
                ->whereNull('check_out_time')
                ->first();

            if ($attendance) {
                $attendance->update($data);
                $attendance->load('employee');
                event(new AttendanceUpdated($attendance));
                return $attendance;
            }
        }
        
        // Regular update by ID
        $attendance = Attendance::findOrFail($id);
        $attendance->update($data);
        $attendance->load('employee');
        event(new AttendanceUpdated($attendance));
        return $attendance;
    }

    public function delete($id)
    {
        $attendance = Attendance::findOrFail($id);
        return $attendance->delete();
    }

    public function getFilteredAttendances($employeeId = null, $divisionId = null, $startDate = null, $endDate = null)
    {
        $query = Attendance::with(['employee', 'employee.division', 'employee.position'])
            ->join('employees', 'attendances.employee_id', '=', 'employees.id')
            ->select('attendances.*')
            ->orderBy('date', 'desc')
            ->orderBy('employees.name');

        if (!$startDate && !$endDate) {
            $today = now()->toDateString();
            $query->where('date', $today);
        }

        $this->scopeByUser($query, 'attendances.employee_id');

        if ($employeeId) {
            $query->where('attendances.employee_id', $employeeId);
        }

        if ($divisionId) {
            $query->whereHas('employee', function ($q) use ($divisionId) {
                $q->where('division_id', $divisionId);
            });
        }

        if ($startDate && $endDate) {
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('date', [$startDate, $endDate])
                    ->orWhere(function ($subQuery) use ($startDate, $endDate) {
                        $subQuery->whereNotNull('end_date')
                            ->where(function ($rangeQuery) use ($startDate, $endDate) {
                                $rangeQuery->where(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '<=', $startDate)
                                        ->where('end_date', '>=', $startDate);
                                })->orWhere(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '<=', $endDate)
                                        ->where('end_date', '>=', $endDate);
                                })->orWhere(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '>=', $startDate)
                                        ->where('end_date', '<=', $endDate);
                                });
                            });
                    });
            });
        } elseif ($startDate) {
            $query->where(function ($q) use ($startDate) {
                $q->where('date', $startDate);
            });
        }

        return $query->orderBy('date', 'desc')->paginate(10);
    }

    public function getMissingCheckoutAttendances($date = null)
    {
        $query = Attendance::whereNotNull('check_in_time')
            ->whereNull('check_out_time');

        if ($date) {
            $query->where('date', $date);
        } else {
            $yesterday = Carbon::now('Asia/Jakarta')->subDay()->toDateString();
            $query->where('date', $yesterday);
        }

        return $query->get();
    }

    public function getFilteredAttendancesForExport($employeeId = null, $divisionId = null, $startDate = null, $endDate = null)
    {
        $query = Attendance::with(['employee', 'employee.division', 'employee.position'])->orderBy('date', 'desc');

        if (!$startDate && !$endDate) {
            $today = now()->toDateString();
            $query->where('date', $today);
        }

        $this->scopeByUser($query, 'employee_id');

        if ($employeeId) {
            $query->where('employee_id', $employeeId);
        }

        if ($divisionId) {
            $query->whereHas('employee', function ($q) use ($divisionId) {
                $q->where('division_id', $divisionId);
            });
        }

        if ($startDate && $endDate) {
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('date', [$startDate, $endDate])
                    ->orWhere(function ($subQuery) use ($startDate, $endDate) {
                        $subQuery->whereNotNull('end_date')
                            ->where(function ($rangeQuery) use ($startDate, $endDate) {
                                $rangeQuery->where(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '<=', $startDate)
                                        ->where('end_date', '>=', $startDate);
                                })->orWhere(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '<=', $endDate)
                                        ->where('end_date', '>=', $endDate);
                                })->orWhere(function ($r) use ($startDate, $endDate) {
                                    $r->where('date', '>=', $startDate)
                                        ->where('end_date', '<=', $endDate);
                                });
                            });
                    });
            });
        } elseif ($startDate) {
            $query->where(function ($q) use ($startDate) {
                $q->where('date', '>=', $startDate)
                    ->orWhere(function ($subQuery) use ($startDate) {
                        $subQuery->whereNotNull('end_date')
                            ->where('date', '<=', $startDate)
                            ->where('end_date', '>=', $startDate);
                    });
            });
        } elseif ($endDate) {
            $query->where(function ($q) use ($endDate) {
                $q->where('date', '<=', $endDate)
                    ->orWhere(function ($subQuery) use ($endDate) {
                        $subQuery->whereNotNull('end_date')
                            ->where('date', '<=', $endDate)
                            ->where('end_date', '>=', $endDate);
                    });
            });
        }

        return $query->get();
    }
}
