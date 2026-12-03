<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class EmployeeService
{
   protected Employee $employeeModel; // Deklarasi properti dengan tipe
   protected UserService $userService; // Deklarasi properti dengan tipe

   public function __construct(Employee $employeeModel, UserService $userService)
   {
      $this->employeeModel = $employeeModel;
      $this->userService = $userService;
   }

   public function createEmployee(array $data)
   {
      try {
         // Akun login dan data karyawan dibuat satu paket: kalau salah satunya gagal, keduanya dibatalkan
         $employee = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $user = User::create([
               'email' => $data['email'],
               'password' => Hash::make($data['password']),
               'employee_id' => null, // Akan diisi setelah employee dibuat
            ]);

            // Nomor karyawan selalu dibuat server: EMP-xxx berikutnya
            \App\Support\EmployeeNik::lock();
            $employeeData = array_merge($data, ['user_id' => $user->id, 'nik' => \App\Support\EmployeeNik::next()]);
            unset($employeeData['email'], $employeeData['password'], $employeeData['contract']);

            $employee = $this->employeeModel->create($employeeData);

            $user->update(['employee_id' => $employee->id]);

            return $employee;
         });
         $user = User::find($employee->user_id);
         try { \App\Support\LeaveBalance::syncColumn($employee); } catch (\Throwable $e) { /* tidak menggagalkan pembuatan karyawan */ }

         Log::info('Employee created successfully', [
            'employee_id' => $employee->id,
            'user_id' => $user->id,
            'email' => $user->email,
         ]);
         return $employee;
      } catch (\Exception $e) {
         Log::error('Failed to create employee', [
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function updateEmployee($id, array $data)
   {
      try {
         $employee = $this->employeeModel->findOrFail($id);
         $employeeData = $data;
         unset($employeeData['contract']);
         $employee->update($employeeData);
         Log::info('Employee updated successfully', [
            'employee_id' => $employee->id,
         ]);
         return $employee;
      } catch (\Exception $e) {
         Log::error('Failed to update employee', [
            'id' => $id,
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function deleteEmployee($id)
   {
      try {
         $employee = $this->employeeModel->findOrFail($id);

         // Cari user berdasarkan employee_id di tabel users
         $user = User::where('employee_id', $id)->first();

         if ($user) {
            $this->userService->deleteUser($user->id);
            Log::info('User associated with employee deleted', [
               'employee_id' => $id,
               'user_id' => $user->id,
               'email' => $user->email,
            ]);
         } else {
            Log::warning('No user found for employee during deletion', [
               'employee_id' => $id,
            ]);
         }

         $employee->delete();
         Log::info('Employee deleted successfully', [
            'employee_id' => $id,
         ]);
      } catch (\Exception $e) {
         Log::error('Failed to delete employee', [
            'id' => $id,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function getAllEmployeesWithRelations($perPage = 5)
   {
      return $this->employeeModel->with(['contracts', 'user', 'division', 'position'])
         ->join('positions', 'employees.position_id', '=', 'positions.id')
         ->orderBy('positions.name')
         ->select('employees.*')
         ->paginate($perPage);
   }

   public function getEmployeeByIdWithRelations($id)
   {
      return $this->employeeModel->with(['contracts', 'user', 'division', 'position'])->findOrFail($id);
   }
}