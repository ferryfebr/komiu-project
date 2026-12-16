<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeSuperAdminCommand extends Command
{
    protected $signature = 'komiu:make-superadmin';

    protected $description = 'Membuat akun super admin (khusus developer) dengan password yang dimasukkan langsung';

    public function handle(): int
    {
        $username = trim((string) $this->ask('Username super admin'));

        if ($username === '') {
            $this->error('Username wajib diisi.');

            return self::FAILURE;
        }

        $existing = User::where('username', $username)->first();

        if ($existing && ! $existing->isSuperAdmin()) {
            $this->error('Username sudah dipakai akun lain.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama', 'Super Admin')) ?: 'Super Admin';
        $password = (string) $this->secret('Password (min. 8 karakter)');

        if (strlen($password) < 8) {
            $this->error('Password minimal 8 karakter.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Ulangi password')) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        if ($existing) {
            $existing->forceFill([
                'name' => $name,
                'role' => 'super_admin',
                'password' => Hash::make($password),
                'is_active' => true,
            ])->save();

            $this->info('Akun super admin diperbarui.');

            return self::SUCCESS;
        }

        User::create([
            'name' => $name,
            'username' => $username,
            'password' => Hash::make($password),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->info('Akun super admin dibuat.');

        return self::SUCCESS;
    }
}
