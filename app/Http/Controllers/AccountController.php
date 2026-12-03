<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

// Kata sandi akun login (tabel users)
class AccountController extends Controller
{
    public const MIN_LENGTH = 8;

    // Ganti kata sandi sendiri: wajib kata sandi saat ini. Sesi lain milik akun ini diakhiri.
    public function changeOwnPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:' . self::MIN_LENGTH . '|max:100',
        ], [
            'password.min' => 'Kata sandi baru minimal ' . self::MIN_LENGTH . ' karakter.',
        ]);
        $user = $request->user();
        abort_unless(Hash::check($data['current_password'], $user->password), 422, 'Kata sandi saat ini tidak sesuai.');
        abort_if(Hash::check($data['password'], $user->password), 422, 'Kata sandi baru harus berbeda dari kata sandi saat ini.');

        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $current = $user->currentAccessToken();
        $user->tokens()->when($current && isset($current->id), fn ($q) => $q->where('id', '!=', $current->id))->delete();

        return response()->json(['status' => 'success', 'message' => 'Kata sandi sudah diganti.']);
    }

    // Admin mengatur ulang kata sandi pengguna lain. Semua sesi pengguna itu diakhiri.
    public function resetPassword(Request $request, string $email): JsonResponse
    {
        $data = $request->validate([
            'password' => 'required|string|min:' . self::MIN_LENGTH . '|max:100',
        ], [
            'password.min' => 'Kata sandi baru minimal ' . self::MIN_LENGTH . ' karakter.',
        ]);
        $user = User::whereRaw('lower(email) = ?', [strtolower($email)])->firstOrFail();
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        if ($user->id !== $request->user()->id) {
            $user->tokens()->delete();
        }

        return response()->json(['status' => 'success', 'message' => 'Kata sandi pengguna sudah diatur ulang.']);
    }
}
