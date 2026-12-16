<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_membuat_super_admin_dari_input(): void
    {
        $this->artisan('komiu:make-superadmin')
            ->expectsQuestion('Username super admin', 'dev')
            ->expectsQuestion('Nama', 'Developer')
            ->expectsQuestion('Password (min. 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi password', 'rahasia123')
            ->assertSuccessful();

        $user = User::where('username', 'dev')->firstOrFail();

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
    }

    public function test_command_menolak_password_pendek(): void
    {
        $this->artisan('komiu:make-superadmin')
            ->expectsQuestion('Username super admin', 'dev')
            ->expectsQuestion('Nama', 'Developer')
            ->expectsQuestion('Password (min. 8 karakter)', 'pendek')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['username' => 'dev']);
    }

    public function test_command_menolak_username_yang_dipakai_akun_lain(): void
    {
        User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'role' => 'kasir',
        ]);

        $this->artisan('komiu:make-superadmin')
            ->expectsQuestion('Username super admin', 'kasir')
            ->assertExitCode(1);
    }
}
