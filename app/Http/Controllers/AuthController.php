<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

class AuthController extends Controller
{
    /**
     * Self-healing helper: ensure users table schema has all required columns and default admin exists.
     */
    public static function ensureUsersTable(): void
    {
        try {
            if (!Schema::hasTable('users')) {
                Artisan::call('migrate', ['--force' => true]);
                return;
            }

            $missingColumns = !Schema::hasColumn('users', 'status_aktif')
                || !Schema::hasColumn('users', 'username')
                || !Schema::hasColumn('users', 'role')
                || !Schema::hasColumn('users', 'id_spg')
                || !Schema::hasColumn('users', 'pin_plain');

            if ($missingColumns) {
                Schema::table('users', function (Blueprint $table) {
                    if (!Schema::hasColumn('users', 'id_spg')) {
                        $table->string('id_spg', 50)->nullable()->unique()->after('id');
                    }
                    if (!Schema::hasColumn('users', 'username')) {
                        $table->string('username', 100)->nullable()->unique()->after('name');
                    }
                    if (!Schema::hasColumn('users', 'pin_plain')) {
                        $table->string('pin_plain', 50)->nullable()->after('email');
                    }
                    if (!Schema::hasColumn('users', 'role')) {
                        $table->string('role', 50)->default('spg')->after('password');
                    }
                    if (!Schema::hasColumn('users', 'status_aktif')) {
                        $table->boolean('status_aktif')->default(true)->after('role');
                    }
                });
            }

            // Ensure superadmin exists
            if (Schema::hasColumn('users', 'username') && User::where('username', 'admin')->count() === 0) {
                User::create([
                    'id_spg' => 'ADM-01',
                    'name' => 'Superadmin AMK',
                    'username' => 'admin',
                    'email' => 'admin@amk.ops',
                    'role' => 'superadmin',
                    'password' => Hash::make('admin123'),
                    'pin_plain' => 'admin123',
                    'status_aktif' => true,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Self-healing users table error: ' . $e->getMessage());
        }
    }

    public function me(Request $request)
    {
        self::ensureUsersTable();
        $user = Auth::user();
        if (!$user) {
            return response()->json(['user' => null]);
        }
        return response()->json(['user' => $user]);
    }

    public function login(Request $request)
    {
        self::ensureUsersTable();

        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $username = trim($request->input('username'));
        $password = trim($request->input('password'));

        // Defensive query in case migration is still propagating
        $query = User::query();
        if (Schema::hasColumn('users', 'username')) {
            $query->where('username', $username);
        } else {
            $query->where('name', $username);
        }

        if (Schema::hasColumn('users', 'status_aktif')) {
            $query->where('status_aktif', true);
        }

        $user = $query->first();

        // Fallback for default superadmin bootstrap
        if (!$user && $username === 'admin') {
            try {
                $user = User::create([
                    'id_spg' => 'ADM-01',
                    'name' => 'Superadmin AMK',
                    'username' => 'admin',
                    'email' => 'admin@amk.ops',
                    'role' => 'superadmin',
                    'password' => Hash::make('admin123'),
                    'pin_plain' => 'admin123',
                    'status_aktif' => true,
                ]);
            } catch (\Throwable $e) {
                // Ignore if created concurrently
            }
        }

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Username tidak ditemukan atau akun dinonaktifkan.',
            ], 401);
        }

        // Support plain PIN or hashed password
        $valid = Hash::check($password, $user->password) || ($user->pin_plain && $user->pin_plain === $password);

        if (!$valid) {
            return response()->json([
                'success' => false,
                'message' => 'PIN / Password salah.',
            ], 401);
        }

        Auth::login($user, true);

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
        if (!$user || $user->role !== 'superadmin') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Superadmin yang dapat mengubah password ini.',
            ], 403);
        }

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:4',
            'new_password_confirmation' => 'required|same:new_password',
        ], [
            'new_password.min' => 'Password baru minimal 4 karakter.',
            'new_password_confirmation.same' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $currentPassword = trim($request->input('current_password'));
        $newPassword = trim($request->input('new_password'));

        $validCurrent = Hash::check($currentPassword, $user->password)
            || ($user->pin_plain && $user->pin_plain === $currentPassword);

        if (!$validCurrent) {
            return response()->json([
                'success' => false,
                'message' => 'Password lama yang Anda masukkan salah.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($newPassword),
            'pin_plain' => $newPassword,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password Superadmin berhasil diperbarui!',
        ]);
    }
}

