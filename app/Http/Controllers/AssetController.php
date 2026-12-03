<?php

namespace App\Http\Controllers;

use App\Services\AssetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;

class AssetController extends Controller
{
    protected AssetService $service;
    protected string $baseImageUrl;

    public function __construct(AssetService $service)
    {
        $this->service = $service;
        $this->baseImageUrl = config('app.url') . '/storage/';
    }

    // Helper Methods
    private function validateAssetData(Request $request): array
    {
        return $request->validate([
            'berita_acara'         => 'required|in:Pengembalian,Serah Terima',
            'nama_barang'          => 'required|string|max:255',
            'jenis_barang'         => 'required|string|max:100',
            'spesifikasi'          => 'required|string',
            'jumlah_barang'        => 'required|integer|min:1',
            'tanggal_terima'       => 'required|date',
            'id_karyawan_penerima' => 'nullable|exists:employees,id',
            'status'               => 'sometimes|in:pending,approved,rejected,in review',
            'reject_reason'        => $this->validateRejectReason($request),
            'gambar_barang'        => 'sometimes|nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);
    }

    private function validateStatusUpdate(Request $request): array
    {
        return $request->validate([
            'status'        => 'required|in:approved,rejected,in review',
            'reject_reason' => $this->validateRejectReason($request),
        ]);
    }

    private function validateRejectReason(Request $request): array
    {
        return [
            'nullable',
            'string',
            'max:500',
            function ($attribute, $value, $fail) use ($request) {
                if ($request->input('status') === 'rejected' && (is_null($value) || trim($value) === '')) {
                    $fail('Alasan penolakan wajib diisi saat status ditolak.');
                }
            }
        ];
    }

    private function storeImage(Request $request): ?array
    {
        if ($request->hasFile('gambar_barang')) {
            $file = $request->file('gambar_barang');
            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $path = 'assets/images';

            Storage::disk('public')->makeDirectory($path);
            $relativePath = $path . '/' . $filename;
            Storage::disk('public')->put($relativePath, file_get_contents($file));

            return [
                'filename' => $filename,
                'path'     => 'storage/' . $relativePath,
            ];
        }
        return null;
    }

    private function deleteImage(?string $photoUrl): bool
    {
        if ($photoUrl && Storage::disk('public')->exists($photoUrl)) {
            Storage::disk('public')->delete($photoUrl);
            return true;
        }
        return false;
    }

    private function getAuthenticatedEmployee()
    {
        $user = Auth::user();
        if (!$user) {
            Log::error('No authenticated user found');
            abort(401, 'Unauthenticated');
        }

        $employee = $user->employee;
        if (!$employee) {
            Log::error('Employee not found for user', ['user_id' => $user->id, 'email' => $user->email]);
            abort(403, 'Karyawan tidak ditemukan');
        }

        // Check if there are any HR employees in the system
        $hrEmployee = \App\Models\Employee::whereHas('position', function($query) {
            $query->where('name', 'HR');
        })->first();
        
        // If we need an HR employee and current user is not HR, return the HR employee
        if ($hrEmployee && $employee->position->name !== 'HR') {
            return $hrEmployee;
        }

        return $employee;
    }

    // Controller Methods
    public function index(Request $request)
    {
        try {
            $perPage = max((int) $request->input('per_page', 10), 1);
            $search = $request->input('search');
            $month = $request->input('month'); // Ambil parameter month
            $year = $request->input('year'); // Ambil parameter year
            $employee = Auth::user()->employee;

            $assets = $employee->position->name === 'HR'
                ? $this->service->getAllAssets($perPage, $search, $month, $year)
                : $this->service->getAssetsByKaryawan($employee->id, $perPage, $search, $month, $year);

            return response()->json([
                'data' => $assets->items(),
                'pagination' => [
                    'total'        => $assets->total(),
                    'current_page' => $assets->currentPage(),
                    'last_page'    => $assets->lastPage(),
                    'per_page'     => $assets->perPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validatedData = $this->validateAssetData($request);
            $validatedData['status'] = $validatedData['status'] ?? 'pending';
            $validatedData['employee_id'] = Auth::user()->employee->id;

            $imageData = $this->storeImage($request);
            if ($imageData) {
                $validatedData['gambar_barang'] = $imageData['filename'];
                $validatedData['photo_url'] = $imageData['path'];
            }

            $employee = $this->getAuthenticatedEmployee();
            if($validatedData['berita_acara'] === 'Pengembalian') {
                $validatedData['id_karyawan'] = $employee->id;
                $validatedData['id_karyawan_penerima'] = $validatedData['id_karyawan_penerima'] ?? $employee->id;
            } else {
                $penerima = $validatedData['id_karyawan_penerima'];
                $validatedData['id_karyawan'] = $penerima;
                $validatedData['id_karyawan_penerima'] = $employee->id;
            }

            $asset = $this->service->createAsset($validatedData);

            return response()->json(['message' => 'Asset berhasil ditambahkan', 'data' => $asset], 201);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function show($id)
    {
        try {
            $asset = $this->service->getAssetById($id);
            if (!$asset) {
                return response()->json(['message' => 'Aset tidak ditemukan'], 404);
            }
            return response()->json($asset, 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $asset = $this->service->getAssetById($id);
            if (!$asset) {
                return response()->json(['message' => 'Aset tidak ditemukan'], 404);
            }

            $validatedData = $request->has('status') && !$request->has('nama_barang') && !$request->has('jenis_barang')
                ? $this->validateStatusUpdate($request)
                : $this->validateAssetData($request);

            if ($request->hasFile('gambar_barang')) {
                $this->deleteImage($asset->photo_url);
                $imageData = $this->storeImage($request);
                $validatedData['gambar_barang'] = $imageData['filename'];
                $validatedData['photo_url'] = $imageData['path'];
            } elseif ($request->boolean('remove_image')) {
                $this->deleteImage($asset->photo_url);
                $validatedData['gambar_barang'] = null;
                $validatedData['photo_url'] = null;
            }

            $updatedAsset = $this->service->updateAsset($id, $validatedData);
            return response()->json(['message' => 'Asset berhasil diperbarui', 'data' => $updatedAsset], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $asset = $this->service->getAssetById($id);
            if (!$asset) {
                return response()->json(['message' => 'Aset tidak ditemukan'], 404);
            }

            $this->deleteImage($asset->photo_url);
            $this->service->deleteAsset($id);

            return response()->json(['message' => 'Asset berhasil dihapus'], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function approve($id)
    {
        try {
            $asset = $this->service->getAssetById($id);
            if (!$asset) {
                return response()->json(['message' => 'Aset tidak ditemukan'], 404);
            }

            $this->service->updateAsset($id, ['status' => 'approved']);
            return response()->json(['message' => 'Aset berhasil disetujui'], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }

    public function reject(Request $request, $id)
    {
        try {
            $asset = $this->service->getAssetById($id);
            if (!$asset) {
                return response()->json(['message' => 'Aset tidak ditemukan'], 404);
            }

            $validated = $request->validate(['reject_reason' => 'required|string|max:500']);
            $this->service->updateAsset($id, [
                'status'        => 'rejected',
                'reject_reason' => $validated['reject_reason'],
            ]);

            return response()->json(['message' => 'Aset berhasil ditolak'], 200);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Terjadi kesalahan server'], 500);
        }
    }
}