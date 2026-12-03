<?php

namespace App\Services;

use App\Repositories\AssetRepository;
use App\Events\AssetCreated;
use App\Events\AssetUpdated;
use App\Events\AssetDeleted;
use App\Models\Asset;
use Illuminate\Support\Facades\Log;

class AssetService
{
    protected $repository;

    public function __construct(AssetRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getAllAssets($perPage, $search = null, $month = null, $year = null)
    {
        $query = Asset::with(['karyawan', 'karyawanPenerima']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_barang', 'LIKE', "%{$search}%") 
                    ->orWhere('jenis_barang', 'LIKE', "%{$search}%")
                    ->orWhere('spesifikasi', 'LIKE', "%{$search}%");
            });
        }

        // Tambahkan filter berdasarkan bulan dan tahun
        if ($month) {
            $query->whereMonth('created_at', $month);
        }
        if ($year) {
            $query->whereYear('created_at', $year);
        }

        return $query->paginate($perPage);
    }

    public function getAssetsByKaryawan($employeeId, $perPage, $search = null, $month = null, $year = null)
    {
        $query = Asset::with(['karyawan', 'karyawanPenerima'])
            ->where('employee_id', $employeeId)
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_barang', 'LIKE', "%{$search}%")
                    ->orWhere('jenis_barang', 'LIKE', "%{$search}%")
                    ->orWhere('spesifikasi', 'LIKE', "%{$search}%");
            });
        }

        // Tambahkan filter berdasarkan bulan dan tahun
        if ($month) {
            $query->whereMonth('created_at', $month);
        }
        if ($year) {
            $query->whereYear('created_at', $year);
        }

        return $query->paginate($perPage);
    }

    public function getAssetById($id)
    {
        $asset = $this->repository->findById($id);
        Log::info('Fetched asset with relations', ['asset' => $asset]);
        return $asset;
    }

    public function createAsset(array $data)
    {
        $asset = $this->repository->create($data);

        event(new AssetCreated($asset));

        $hrUsers = \App\Models\User::whereHas('employee.position', function ($query) {
            $query->where('name', 'HR');
        })->get();

        if ($hrUsers->count() > 0) {
            $notificationService = app(\App\Services\NotificationService::class);

            foreach ($hrUsers as $hrUser) {
                $notificationService->create(
                    $hrUser->id,
                    'Asset Baru Dibuat',
                    'Asset baru "' . $data['nama_barang'] . '" telah dibuat.',
                    'asset',
                    [
                        'id' => $asset->id_asset,
                        'name' => $asset->nama_barang,
                        'type' => $asset->jenis_barang,
                        'specification' => $asset->spesifikasi
                    ],
                    $asset
                );
            }
        }

        return $asset;
    }

    public function updateAsset($id, array $data)
    {
        $asset = $this->repository->update($id, $data);
        if ($asset) {
            $asset = $this->repository->findById($id);
            event(new AssetUpdated($asset));
        }
        return $asset;
    }

    public function deleteAsset($id)
    {
        $asset = $this->repository->findById($id);
        if (!$asset) {
            return null;
        }

        $assetId = $asset->id_asset;
        $deleted = $this->repository->delete($id);

        if ($deleted) {
            event(new AssetDeleted($assetId));
        }

        return $deleted;
    }
}