<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_owner_diarahkan_ke_dashboard(): void
    {
        User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);

        $this->post(route('login'), ['username' => 'owner', 'password' => 'password123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_login_kasir_diarahkan_ke_kasir(): void
    {
        User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $this->post(route('login'), ['username' => 'kasir', 'password' => 'password123'])
            ->assertRedirect(route('pos.index'));
    }

    public function test_login_super_admin_dan_spv_diarahkan_ke_dashboard(): void
    {
        foreach ([['superadmin', 'super_admin'], ['spv', 'spv']] as [$username, $role]) {
            User::create([
                'name' => ucfirst($role),
                'username' => $username,
                'password' => 'password123',
                'role' => $role,
            ]);

            $this->post(route('login'), ['username' => $username, 'password' => 'password123'])
                ->assertRedirect(route('dashboard'));

            $this->assertAuthenticated();
            $this->post(route('logout'))->assertRedirect(route('login'));
        }
    }

    public function test_halaman_login_tidak_menampilkan_akun_demo(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Akun demo')
            ->assertDontSee('owner123')
            ->assertDontSee('kasir123');
    }

    public function test_password_salah_ditolak(): void
    {
        User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);

        $this->from(route('login'))
            ->post(route('login'), ['username' => 'owner', 'password' => 'salah'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir', 'is_active' => false]);

        $this->from(route('login'))
            ->post(route('login'), ['username' => 'kasir', 'password' => 'password123'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
