<?php

namespace App\Repositories;

use App\Models\Contract;
use Illuminate\Database\Eloquent\Builder;

class ContractRepository
{
    protected $model;

    public function __construct(Contract $contract)
    {
        $this->model = $contract;
    }

    public function create(array $data)
    {
        return $this->model->create($data);
    }

    public function update($id, array $data)
    {
        $contract = $this->model->findOrFail($id);
        $contract->update($data);
        return $contract->fresh();
    }

    public function findFirstByEmployeeId($employeeId)
    {
        return $this->model->where('employee_id', $employeeId)->first();
    }

    public function deleteByEmployeeId($employeeId)
    {
        return $this->model->where('employee_id', $employeeId)->delete();
    }

    public function delete($id)
    {
        $contract = $this->model->findOrFail($id);
        return $contract->delete();
    }

    public function getAllWithRelations($employeeId = null): Builder
    {
        $query = $this->model->query()
            ->select('contracts.*')
            ->with(['employee' => function ($query) {
                $query->select('id', 'nik', 'name', 'division_id', 'position_id', 'place_of_birth', 'birth_date')
                    ->with(['division' => function ($q) {
                        $q->select('id', 'name');
                    }, 'position' => function ($q) {
                        $q->select('id', 'name');
                    }]);
            }]);

        if ($employeeId) {
            $query->where('employee_id', $employeeId);
        }

        return $query;
    }

    public function findByIdWithRelations($id)
    {
        return $this->model->with(['employee' => function ($query) {
            $query->select('id', 'nik', 'name', 'division_id', 'position_id', 'place_of_birth', 'birth_date')
                ->with(['division' => function ($q) {
                    $q->select('id', 'name');
                }, 'position' => function ($q) {
                    $q->select('id', 'name');
                }]);
        }])->findOrFail($id);
    }
}
