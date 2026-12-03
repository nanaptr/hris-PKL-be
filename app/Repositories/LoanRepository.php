<?php

namespace App\Repositories;

use App\Models\Loan;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class LoanRepository
{
   protected $model;

   public function __construct(Loan $model)
   {
      $this->model = $model;
   }

   public function all(int $perPage): LengthAwarePaginator
   {
      return $this->model->orderBy('employee_name', 'asc')->paginate($perPage);
   }

   public function getAllPaginated(int $perPage, ?string $search = null, ?callable $scope = null): LengthAwarePaginator
   {
      $query = $this->model->latest();

      if ($scope) {
         $scope($query);
      }

      if ($search) {
         $search = strtolower($search); // lowercase input
         $query->where(function ($q) use ($search) {
            $q->whereRaw('LOWER(employee_name) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('CAST(amount AS CHAR) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('LOWER(loan_type) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('LOWER(status) LIKE ?', ["%{$search}%"]);
         });
      }

      $loans = $query->paginate($perPage);
      Log::info('Retrieved paginated loans', [
         'search' => $search,
         'total' => $loans->total(),
         'perPage' => $perPage,
         'currentPage' => $loans->currentPage()
      ]);
      return $loans;
   }

   public function find($id): ?Loan
   {
      return $this->model->find($id);
   }

   public function create(array $data): Loan
   {
      return $this->model->create($data);
   }

   public function update($id, array $data): ?Loan
   {
      $loan = $this->find($id);
      if (!$loan) {
         return null;
      }
      $loan->update($data);
      return $loan->fresh();
   }

   public function delete($id): bool
   {
      $loan = $this->find($id);
      if (!$loan) {
         return false;
      }
      return $loan->delete();
   }

   /** Catatan: kolom loans.user_id berisi users.id, bukan employees.id. */
   public function getByUserId(int $userId, int $perPage, ?string $search = null): LengthAwarePaginator
   {
      $employeeId = $userId;
      $query = $this->model->where('user_id', $userId)->orderBy('submission_date', 'desc');

      if ($search) {
         $search = strtolower($search);
         $query->where(function ($q) use ($search) {
            $q->whereRaw('LOWER(employee_name) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('CAST(amount AS CHAR) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('LOWER(loan_type) LIKE ?', ["%{$search}%"])
               ->orWhereRaw('LOWER(status) LIKE ?', ["%{$search}%"]);
         });
      }

      $loans = $query->paginate($perPage);
      Log::info('Retrieved employee loans', [
         'employee_id' => $employeeId,
         'search' => $search,
         'total' => $loans->total(),
         'perPage' => $perPage,
         'currentPage' => $loans->currentPage()
      ]);
      return $loans;
   }
}
