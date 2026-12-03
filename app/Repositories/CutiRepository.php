<?php

namespace App\Repositories;

use App\Models\Cuti;
use Illuminate\Support\Facades\Log;

class CutiRepository
{
    protected $model;

    public function __construct(Cuti $cuti)
    {
        $this->model = $cuti;
    }

    public function getAll($perPage = 10, $page = 1, $status = null): array
    {
        $query = $this->model->query();

        if ($status) {
            $query->where('status', $status);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage()
        ];
    }

    public function find(string $id)
    {
        return $this->model->where('id_cuti', $id)->first(); // Gunakan id_cuti
    }

    public function create(array $data)
{
    Log::info('Attempting to create cuti in repository:', $data);
    try {
        $cuti = $this->model->create($data);
        Log::info('Cuti created in repository:', $cuti->toArray());
        return $cuti;
    } catch (\Exception $e) {
        Log::error('Error in creating cuti in repository:', ['error' => $e->getMessage()]);
        throw $e;
    }
}


    public function update(string $id, array $data)
    {
        $cuti = $this->find($id);
        if (!$cuti) {
            throw new \Exception('Leave request not found');
        }
        $cuti->update($data);
        return $cuti->refresh();
    }

    public function delete(string $id)
    {
        $cuti = $this->find($id);
        if (!$cuti) {
            throw new \Exception('Leave request not found');
        }
        $cuti->delete();
        return true;
    }
}
