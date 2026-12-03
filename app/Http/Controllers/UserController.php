<?php

namespace App\Http\Controllers;

use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

class UserController extends Controller
{
    protected $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    // Menampilkan daftar user
    public function index()
    {
        $users = $this->userService->getAllUsers();
        return response()->json($users);
    }

    // Menambahkan user baru
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
        ]);

        $user = $this->userService->createUser($validatedData);
        return response()->json($user, 201);
    }

    // Menampilkan detail user berdasarkan ID
    public function show($id)
    {
        $user = $this->userService->getUserById($id);
        return response()->json($user);
    }

    // Memperbarui data user
    public function update(Request $request, $id)
    {
        $validatedData = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|unique:users,email,' . $id,
            'password' => 'sometimes|required|string|min:6',
        ]);

        $user = $this->userService->updateUser($id, $validatedData);
        return response()->json($user);
    }

    // Menghapus user
    public function destroy($id)
    {
        $this->userService->deleteUser($id);
        return response()->json(['message' => 'User deleted successfully']);
    }

    // Menangani login tanpa token
    public function login(Request $request)
    {
        $validatedData = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        try {
            $credentials = $request->only('email', 'password');

            // Cek apakah login berhasil
            if (Auth::attempt($credentials)) {
                $user = Auth::user();

                return response()->json([
                    'message' => 'Login berhasil',
                    'user' => $user
                ], 200);
            }

            return response()->json(['message' => 'Invalid credentials'], 401);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }
}
