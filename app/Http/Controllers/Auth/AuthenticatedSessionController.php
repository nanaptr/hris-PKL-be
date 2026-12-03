<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthenticatedSessionController extends Controller
{
    public function login(LoginRequest $request)
    {
        if (Auth::check()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda sudah login.'
            ], 401);
        }
        
        $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $credentials = $request->only('email', 'password');

        // Batasi tebakan kata sandi: maks. 5 percobaan gagal per email + IP, lalu tunggu 1 menit
        $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        if (!Auth::attempt($credentials)) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json([
                'status' => 'error',
                'message' => 'Email atau Password Salah.'
            ], 401);
        }
        RateLimiter::clear($throttleKey);

        $user = $request->user();

        // Akun yang dinonaktifkan HR/Admin (employeeMeta.status) tidak boleh masuk
        $meta = \DB::table('records')->where(['collection' => 'employeeMeta', 'id' => strtolower($user->email)])->first();
        if ($meta && (json_decode($meta->data, true)['status'] ?? 'Active') === 'Inactive') {
            Auth::guard('web')->logout();
            return response()->json([
                'status' => 'error',
                'message' => 'Akun Anda sedang dinonaktifkan. Hubungi HR atau Admin.'
            ], 403);
        }

        $tokenName = 'auth_token_' . now()->timestamp;
        $randomToken = \Illuminate\Support\Str::random(40);
        
        $expiration = $request->boolean('remember') ? now()->addDays(7) : now()->addDay();
        $token = $user->createToken($tokenName, ['*'], $expiration)->plainTextToken;
        $token = preg_replace('/^\d+\|/', '', $token);

        if ($request->boolean('remember')) {
            $request->session()->put('auth.remember', true);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Successfully logged in',
            'data' => [
                'user' => $user->load(['employee', 'employee.position', 'employee.division']),
                'token' => $token,
                'expires_at' => $expiration->toDateTimeString()
            ]
        ], 200);
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $token = $request->user()->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            Auth::guard('web')->logout();

            return response()->json([
                'status' => 'success',
                'message' => 'Successfully logged out from this device'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Logout failed: ' . $e->getMessage()
            ], 500);
        }
    }
}
