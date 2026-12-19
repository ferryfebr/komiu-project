<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $username, string $role, ?string $pin = '482615', bool $active = true): User
    {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'password' => 'password123',
            'pin_hash' => $pin ? Hash::make($pin) : null,
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    public function test_halaman_login_menampilkan_profil_staff_tanpa_owner_dan_super_admin(): void
    {
        $this->makeUser('kasir', 'kasir');
        $this->makeUser('spv', 'spv');
        $this->makeUser('owner', 'owner');
        $this->makeUser('superadmin', 'super_admin');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Kasir')
            ->assertSee('Spv')
            ->assertDontSee('owner123')
            ->assertDontSee('kasir123')
            ->assertDontSee('Super Admin');
    }

    public function test_login_pin_kasir_diarahkan_ke_halaman_kasir(): void
    {
        $kasir = $this->makeUser('kasir', 'kasir');

        $this->post(route('login.pin.submit'), ['user_id' => $kasir->id, 'pin' => '482615'])
            ->assertRedirect(route('pos.index'));

        $this->assertAuthenticatedAs($kasir);
    }

    public function test_login_pin_spv_kitchen_bar_diarahkan_sesuai_peran(): void
    {
        $cases = [
            ['spv', 'spv', route('dashboard')],
            ['kitchen', 'kitchen', route('inventory.index')],
            ['bar', 'bar', route('inventory.index')],
        ];

        foreach ($cases as [$username, $role, $expected]) {
            $user = $this->makeUser($username, $role);

            $this->post(route('login.pin.submit'), ['user_id' => $user->id, 'pin' => '482615'])
                ->assertRedirect($expected);

            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'))->assertRedirect(route('login'));
        }
    }

    public function test_pin_salah_ditolak_dan_dibatasi(): void
    {
        $kasir = $this->makeUser('kasir', 'kasir');

        $this->from(route('login.pin', $kasir))
            ->post(route('login.pin.submit'), ['user_id' => $kasir->id, 'pin' => '111112'])
            ->assertRedirect(route('login.pin', $kasir))
            ->assertSessionHasErrors('pin');

        $this->assertGuest();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.pin.submit'), ['user_id' => $kasir->id, 'pin' => '111112']);
        }

        $this->post(route('login.pin.submit'), ['user_id' => $kasir->id, 'pin' => '482615'])
            ->assertSessionHasErrors('pin');

        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_login_pin(): void
    {
        $kasir = $this->makeUser('kasir', 'kasir', active: false);

        $this->get(route('login.pin', $kasir))->assertRedirect(route('login'));

        $this->post(route('login.pin.submit'), ['user_id' => $kasir->id, 'pin' => '482615'])
            ->assertSessionHasErrors('pin');

        $this->assertGuest();
    }

    public function test_owner_tidak_bisa_login_lewat_pin_profil(): void
    {
        $owner = $this->makeUser('owner', 'owner');

        $this->get(route('login.pin', $owner))->assertRedirect(route('login'));

        $this->post(route('login.pin.submit'), ['user_id' => $owner->id, 'pin' => '482615'])
            ->assertSessionHasErrors('pin');

        $this->assertGuest();
    }

    public function test_owner_login_memerlukan_username_password_dan_pin(): void
    {
        $owner = $this->makeUser('owner', 'owner');

        $this->post(route('login.owner.submit'), [
            'username' => 'owner',
            'password' => 'salah',
            'pin' => '482615',
        ])->assertSessionHasErrors('username');

        $this->post(route('login.owner.submit'), [
            'username' => 'owner',
            'password' => 'password123',
            'pin' => '111112',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();

        $this->post(route('login.owner.submit'), [
            'username' => 'owner',
            'password' => 'password123',
            'pin' => '482615',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($owner);
    }

    public function test_owner_tanpa_pin_tidak_bisa_login(): void
    {
        $this->makeUser('owner', 'owner', pin: null);

        $this->post(route('login.owner.submit'), [
            'username' => 'owner',
            'password' => 'password123',
            'pin' => '482615',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_super_admin_login_lewat_akses_sistem_dan_diarahkan_ke_storage(): void
    {
        $superAdmin = $this->makeUser('superadmin', 'super_admin', pin: null);

        $this->post(route('login.system.submit'), [
            'username' => 'superadmin',
            'password' => 'password123',
        ])->assertRedirect(route('storage.index'));

        $this->assertAuthenticatedAs($superAdmin);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_owner_tidak_bisa_login_lewat_akses_sistem_dan_super_admin_tidak_bisa_lewat_owner(): void
    {
        $owner = $this->makeUser('owner', 'owner');
        $superAdmin = $this->makeUser('superadmin', 'super_admin', pin: null);

        $this->post(route('login.system.submit'), [
            'username' => 'owner',
            'password' => 'password123',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->post(route('login.owner.submit'), [
            'username' => 'superadmin',
            'password' => 'password123',
            'pin' => '482615',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = $this->makeUser('owner', 'owner');

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
