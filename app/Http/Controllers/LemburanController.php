<?php

namespace App\Http\Controllers;

use App\Models\Lemburan;
use App\Services\LemburService;
use Illuminate\Http\Request;

class LemburanController extends Controller
{
    protected $lemburService;

    public function __construct(LemburService $lemburService)
    {
        $this->lemburService = $lemburService;
    }

    public function index(Request $request)
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        
        $result = $this->lemburService->getAllLemburan($startDate, $endDate);
        
        return response()->json([
            'data' => $result['data']->items(),
            'total_lembur' => $result['total_lembur'],
            'current_page' => $result['data']->currentPage(),
            'per_page' => $result['data']->perPage(),
            'total' => $result['data']->total()
        ]);
    }

    public function indexByKaryawan(Request $request, $id)
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $result = $this->lemburService->getByKaryawan($id, $startDate, $endDate);

        return response()->json([
            'data' => $result['data']->items(),
            'total_lembur' => $result['total_lembur'],
            'current_page' => $result['data']->currentPage(),
            'per_page' => $result['data']->perPage(),
            'total' => $result['data']->total()
        ]);
    }

    public function getStats($id)
    {
        try {
            $stats = $this->lemburService->getStats($id);
            return response()->json($stats);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to get stats',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function indexByKaryawanAll($id, Request $request)
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $status = $request->query('status');
        
        $data = $this->lemburService->getAllByKaryawan($id, $startDate, $endDate, $status);

        return response()->json([
            'data' => $data,
        ]);
    }

    public function show($id)
    {
        try {
            $data = $this->lemburService->getLemburanById($id);

            return response()->json([
                'message' => 'Berhasil menampilkan data',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Data tidak ditemukan',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    public function store(Request $request)
    {
        try {
            $data = $this->lemburService->createLemburan($request);

            return response()->json([
                'message' => 'Data berhasil disimpan',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal menyimpan data',
                'error' => $e->getMessage()
            ], 422);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $lemburan = Lemburan::findOrFail($id);
            $data = $this->lemburService->updateLemburan($request, $lemburan);

            return response()->json([
                'message' => 'Data berhasil diupdate',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengupdate data',
                'error' => $e->getMessage()
            ], 422);
        }
    }

    public function status(Request $request, $id)
    {
        try {
            $lemburan = Lemburan::findOrFail($id);
            $request->validate([
                'status' => 'required',
                'alasan_penolakan' => 'required_if:status,rejected',
            ]);

            $data = $this->lemburService->updateStatus(
                $lemburan, 
                $request->status, 
                $request->alasan_penolakan
            );

            return response()->json([
                'message' => 'Status berhasil diupdate',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengupdate status',
                'error' => $e->getMessage()
            ], 422);
        }
    }

    public function destroy($id)
    {
        try {
            $lemburan = Lemburan::findOrFail($id);
            $this->lemburService->deleteLemburan($lemburan);

            return response()->json([
                'message' => 'Data berhasil dihapus'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal menghapus data',
                'error' => $e->getMessage()
            ], 422);
        }
    }

    public function getLemburanMaster($employeeId)
    {
        try {
            $lemburanMaster = $this->lemburService->getLemburanMasterByEmployee($employeeId);

            if (!$lemburanMaster) {
                return response()->json([
                    'message' => 'Tidak ada data lemburan master untuk karyawan ini'
                ], 404);
            }

            return response()->json([
                'message' => 'Data lemburan master berhasil diambil',
                'data' => $lemburanMaster
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengambil data lemburan master',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getReportDetails(Request $request)
    {
        try {
            $lemburans = $this->lemburService->getReportDetails($request);
            
            return response()->json([
                'message' => 'Lemburan details retrieved successfully',
                'data' => $lemburans
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve lemburan details',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getLemburanMasterByDivision($divisionId, $userId)
    {
        try {
            $result = $this->lemburService->getLemburanMasterByDivision($divisionId, $userId);

            if ($result['data']->isEmpty()) {
                return response()->json([
                    'message' => 'Tidak ada data lemburan master untuk divisi ini'
                ], 404);
            }

            return response()->json([
                'message' => 'Data lemburan master berhasil diambil',
                'data' => $result['data']->items(),
                'current_page' => $result['data']->currentPage(),
                'per_page' => $result['data']->perPage(),
                'total' => $result['data']->total(),
                'total_lemburan' => $result['total_lemburan'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengambil data lemburan master',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getAllLemburanMasters(Request $request)
    {
        try {
            $result = $this->lemburService->getAllLemburanMasters();

            return response()->json([
                'message' => 'Data lemburan master berhasil diambil',
                'data' => $result['data']->items(),
                'current_page' => $result['data']->currentPage(),
                'per_page' => $result['data']->perPage(),
                'total' => $result['data']->total(),
                'total_lemburan' => $result['total_lemburan'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengambil data lemburan master',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getAllLemburanMastersFiltered(Request $request)
    {
        try {
            $result = $this->lemburService->getAllLemburanMastersFiltered($request);

            return response()->json([
                'message' => 'Data lemburan master berhasil diambil',
                'data' => $result['data']->items(),
                'current_page' => $result['data']->currentPage(),
                'per_page' => $result['data']->perPage(),
                'total' => $result['data']->total(),
                'last_page' => $result['data']->lastPage(),
                'total_lemburan' => $result['total_lemburan'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Gagal mengambil data lemburan master',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getReportGrouped(Request $request)
    {
        try {
            $summary = $this->lemburService->getReportGrouped($request);

            return response()->json([
                'message' => 'Grouped lemburan report retrieved successfully',
                'summary' => $summary,
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve grouped lemburan report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportLemburanReport(Request $request)
    {
        try {
            $result = $this->lemburService->exportLemburanReport($request);
            
            return response()->json([
                'message' => 'Export job started successfully',
                'download_url' => $result['download_url'],
                'filename' => $result['filename']
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Export failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}