<?php

namespace App\Repositories;

use App\Models\Asset;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class AssetRepository
{
    public function getAll(int $perPage = 10): LengthAwarePaginator
    {
        return Asset::with(['karyawan', 'karyawanPenerima'])->paginate($perPage);
    }

    public function getByKaryawan($id_karyawan, $perPage = 10)
    {
        return Asset::with(['karyawan', 'karyawanPenerima']) // Pastikan relasi dimuat
            ->where('id_karyawan', $id_karyawan)
            ->paginate($perPage);
    }


    public function findById($id)
    {
        $asset = Asset::with(['karyawan', 'karyawanPenerima'])->where('id_asset', $id)->first();
        Log::info('Asset fetched with relations', [
            'id' => $id,
            'asset' => $asset ? $asset->toArray() : null,
            'karyawan' => $asset && $asset->karyawan ? $asset->karyawan->toArray() : null,
            'karyawanPenerima' => $asset && $asset->karyawanPenerima ? $asset->karyawanPenerima->toArray() : null,
        ]);
        return $asset;
    }


    public function create(array $data)
    {
        return Asset::create($data);
    }

    public function update($id, array $data)
    {
        $asset = Asset::where('id_asset', $id)->first();
        if (!$asset) {
            return null;
        }
        $asset->update($data);
        return $asset;
    }

    public function delete($id)
    {
        $asset = Asset::where('id_asset', $id)->first();
        if (!$asset) {
            return null;
        }
        $asset->delete();
        return $asset;
    }
}
