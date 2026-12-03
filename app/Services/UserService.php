<?php

namespace App\Services;

use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class UserService
{
   protected $userRepository;

   public function __construct(UserRepository $userRepository)
   {
      $this->userRepository = $userRepository;
   }

   public function getAllUsers()
   {
      try {
         $users = $this->userRepository->getAll();
         Log::info('Successfully fetched all users', ['count' => $users->count()]);
         return $users;
      } catch (\Exception $e) {
         Log::error('Failed to fetch all users', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function createUser(array $data)
   {
      try {
         // Basic validation (extend as needed)
         if (empty($data['email']) || empty($data['password'])) {
            throw new ValidationException('Email and password are required');
         }

         $data['password'] = Hash::make($data['password']);
         $user = $this->userRepository->create($data);
         Log::info('User created successfully', [
            'user_id' => $user->id,
            'email' => $user->email,
         ]);
         return $user;
      } catch (\Exception $e) {
         Log::error('Failed to create user', [
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function getUserById($id)
   {
      try {
         $user = $this->userRepository->findById($id);
         Log::info('Successfully fetched user by ID', ['user_id' => $id]);
         return $user;
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found', ['user_id' => $id]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to fetch user by ID', [
            'user_id' => $id,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function updateUser($id, array $data)
   {
      try {
         if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
         } else {
            unset($data['password']);
         }

         $user = $this->userRepository->update($id, $data);
         Log::info('User updated successfully', [
            'user_id' => $id,
            'email' => $user->email,
         ]);
         return $user;
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found during update', ['user_id' => $id]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to update user', [
            'user_id' => $id,
            'data' => $data,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }

   public function deleteUser($id): void
   {
      try {
         $this->userRepository->delete($id);
         Log::info('User deleted successfully', ['user_id' => $id]);
      } catch (ModelNotFoundException $e) {
         Log::warning('User not found during deletion', ['user_id' => $id]);
         throw $e;
      } catch (\Exception $e) {
         Log::error('Failed to delete user', [
            'user_id' => $id,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
         ]);
         throw $e;
      }
   }
}
