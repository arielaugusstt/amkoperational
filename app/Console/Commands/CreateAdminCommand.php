<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'amk:create-admin {username?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Membuat akun Superadmin baru secara aman (interaktif)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('=== PEMBUATAN AKUN SUPERADMIN AMK OPERATIONAL ===');

        $username = $this->argument('username') ?: $this->ask('Masukkan username Superadmin', 'admin');
        $username = trim($username);

        $existing = User::where('username', $username)->first();
        if ($existing) {
            if (! $this->confirm("User dengan username '{$username}' sudah ada. Apakah Anda ingin memperbarui password-nya menjadi Superadmin?", true)) {
                $this->warn('Dibatalkan.');

                return self::SUCCESS;
            }
        }

        $password = $this->secret('Masukkan password Superadmin (minimal 8 karakter)');
        if (! $password || strlen($password) < 8) {
            $this->error('Password minimal harus 8 karakter!');

            return self::FAILURE;
        }

        $passwordConfirmation = $this->secret('Ketik ulang password untuk konfirmasi');
        if ($password !== $passwordConfirmation) {
            $this->error('Konfirmasi password tidak cocok!');

            return self::FAILURE;
        }

        $name = $this->ask('Nama Lengkap', $existing ? $existing->name : 'Superadmin AMK');
        $email = $this->ask('Email', $existing ? $existing->email : $username.'@amk.ops');

        if ($existing) {
            $existing->update([
                'name' => $name,
                'email' => $email,
                'role' => 'superadmin',
                'password' => Hash::make($password),
                'status_aktif' => true,
            ]);
            $this->info("Akun Superadmin '{$username}' berhasil diperbarui!");
        } else {
            User::create([
                'id_spg' => 'ADM-'.str_pad((string) (User::count() + 1), 2, '0', STR_PAD_LEFT),
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'role' => 'superadmin',
                'password' => Hash::make($password),
                'status_aktif' => true,
            ]);
            $this->info("Akun Superadmin '{$username}' berhasil dibuat!");
        }

        return self::SUCCESS;
    }
}
