<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function me(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['user' => null]);
        }

        return response()->json(['user' => $user]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean',
        ]);

        $username = trim($request->input('username'));
        $password = trim($request->input('password'));
        $remember = (bool) $request->boolean('remember', false);

        // Rate limiting: 5 attempts per minute per username + IP
        $throttleKey = Str::lower($username).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $user = User::where('username', $username)->first();

        // Check if user exists and is active
        if ($user && ! $user->status_aktif) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan.',
            ], 403);
        }

        // Validate password strictly using Hash::check (never plain PIN)
        if (! $user || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'success' => false,
                'message' => 'Username atau PIN salah.',
            ], 401);
        }

        // Login successful: clear rate limiter, log in, regenerate session
        RateLimiter::clear($throttleKey);
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'user' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    public function changePassword(Request $request)
    {
        $user = Auth::user();
        if (! $user || $user->role !== 'superadmin') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Superadmin yang dapat mengubah password ini.',
            ], 403);
        }

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8',
            'new_password_confirmation' => 'required|same:new_password',
        ], [
            'new_password.min' => 'Password baru minimal 8 karakter.',
            'new_password_confirmation.same' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $currentPassword = trim($request->input('current_password'));
        $newPassword = trim($request->input('new_password'));

        if (! Hash::check($currentPassword, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password lama yang Anda masukkan salah.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($newPassword),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password Superadmin berhasil diperbarui!',
        ]);
    }
}
