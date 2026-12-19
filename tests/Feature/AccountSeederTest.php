<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_seeder_membuat_akun_semua_role_dan_bisa_diverifikasi(): void
    {
        $this->seed(AccountSeeder::class);

        $this->assertSame(6, User::count());

        foreach (AccountSeeder::accounts() as $expected) {
            $user = User::where('username', $expected['username'])->firstOrFail();

            $this->assertSame($expected['role'], $user->role->value);
            $this->assertTrue($user->is_active);
            $this->assertTrue(password_verify($expected['password'], $user->password));
            $this->assertTrue($user->verifyPin('111111'));
        }
    }

    public function test_account_seeder_idempoten_tidak_menggandakan_akun(): void
    {
        $this->seed(AccountSeeder::class);
        $this->seed(AccountSeeder::class);

        $this->assertSame(6, User::count());
    }
}
