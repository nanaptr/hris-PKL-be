<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CollectiveLeave;
use App\Services\LeaveService;
use Illuminate\Http\Request;

/** CUT-09: HR mengelola cuti bersama; tiap cuti bersama otomatis memotong kuota cuti tahunan semua karyawan. */
class AdminCollectiveLeaveController extends Controller
{
    public function __construct(protected LeaveService $leaveService)
    {
    }

    public function index(Request $request)
    {
        $year = (int) $request->query('year', now()->year);

        return response()->json([
            'message' => 'Collective leaves retrieved successfully',
            'data' => CollectiveLeave::whereYear('date', $year)->orderBy('date')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date|unique:collective_leaves,date',
            'name' => 'required|string|max:150',
        ]);

        $leave = $this->leaveService->addCollectiveLeave($request->user(), $data['date'], $data['name']);

        return response()->json(['message' => 'Collective leave created; annual leave balances were reduced by 1 day.', 'data' => $leave], 201);
    }

    public function destroy(Request $request, CollectiveLeave $collectiveLeave)
    {
        $this->leaveService->removeCollectiveLeave($request->user(), $collectiveLeave);

        return response()->json(['message' => 'Collective leave removed; balances restored.']);
    }
}
