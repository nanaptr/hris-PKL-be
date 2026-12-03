<?php

namespace App\Repositories;

use App\Models\Employee;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Exception;

class EmployeeRepository
{
    protected $model;

    public function __construct(Employee $employee)
    {
        $this->model = $employee;
    }

    public function getAllWithRelations($perPage)
    {
        return $this->model->with(['division:id,name', 'position:id,name', 'user:id,email'])
            ->orderBy('name', 'asc')
            ->paginate($perPage);
    }

    public function findByIdWithRelations($id)
    {
        try {
            return $this->model->with(['division', 'position', 'user'])->findOrFail($id);
        } catch (ModelNotFoundException $e) {
            throw new Exception("Employee tidak ditemukan.");
        }
    }

    public function getAll()
    {
        return $this->model->select('id', 'name', 'nik', 'position_id', 'division_id')->get();
    }

    public function findById($id)
    {
        try {
            return $this->model->findOrFail($id);
        } catch (ModelNotFoundException $e) {
            throw new Exception("Employee tidak ditemukan.");
        }
    }

    public function create(array $data)
    {
        try {
            return $this->model->create($data);
        } catch (Exception $e) {
            Log::error("Gagal membuat employee: " . $e->getMessage());
            throw new Exception("Gagal membuat employee.");
        }
    }

    public function update($id, array $data)
    {
        $employee = $this->findById($id);
        $employee->update($data);
        return $employee;
    }

    public function delete($id)
    {
        $employee = $this->findById($id);

        // Cek apakah ada kontrak yang terkait
        if ($employee->contract()->exists()) {
            throw new Exception('Karyawan memiliki kontrak aktif. Hapus kontrak terlebih dahulu.');
        }

        return $employee->delete();
    }

    public function createContract(Employee $employee, array $data)
    {
        try {
            return $employee->contract()->create($data);
        } catch (Exception $e) {
            Log::error("Gagal membuat kontrak untuk employee ID {$employee->id}: " . $e->getMessage());
            throw new Exception("Gagal membuat kontrak.");
        }
    }
}
