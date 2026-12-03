<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

class UserRepository
{
   protected $model;

   public function __construct(User $user)
   {
      $this->model = $user;
   }

   public function getAll()
   {
      try {
         $users = $this->model->all();
         Log::info('Successfully fetched all users in repository', [
            'count' => $users->count(),
         ]);
         return $users;
      } catch (\Exception $e) {
         Log::error('Failed to fetch all users in repository', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function create(array $data): User
   {
      try {
         $user = $this->model->create($data);
         Log::info('User created successfully in repository', [
            'user_id' => $user->id,
            'email' => $user->email,
         ]);
         return $user;
      } catch (\Exception $e) {
         Log::error('Failed to create user in repository', [
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function findById($id): User
   {
      try {
         $user = $this->model->findOrFail($id);
         Log::info('Successfully fetched user by ID in repository', [
            'user_id' => $id,
         ]);
         return $user;
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found in repository', [
            'user_id' => $id,
         ]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to find user by ID in repository', [
            'user_id' => $id,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function update($id, array $data): User
   {
      try {
         $user = $this->model->findOrFail($id);
         $user->update($data);
         $user = $user->fresh();
         Log::info('User updated successfully in repository', [
            'user_id' => $id,
            'email' => $user->email,
         ]);
         return $user;
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found during update in repository', [
            'user_id' => $id,
         ]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to update user in repository', [
            'user_id' => $id,
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function delete($id): bool
   {
      try {
         $user = $this->model->findOrFail($id);
         $email = $user->email; // Capture email before deletion
         $result = $user->delete();
         Log::info('User deleted successfully in repository', [
            'user_id' => $id,
            'email' => $email,
         ]);
         return $result;
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found during deletion in repository', [
            'user_id' => $id,
         ]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to delete user in repository', [
            'user_id' => $id,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }
}
