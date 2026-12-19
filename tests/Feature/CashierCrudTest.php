<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CashierCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'owner',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin',
            'password' => 'password123',
            'role' => 'super_admin',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function staffPayload(string $role, string $username, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Akun '.$role,
            'username' => $username,
            'password' => 'rahasia123',
            'pin' => '482615',
            'pin_confirmation' => '482615',
            'role' => $role,
            'is_active' => '1',
        ], $overrides);
    }

    public function test_owner_bisa_membuat_akun_spv_kasir_kitchen_dan_bar(): void
    {
        $roles = [
            Role::Spv->value => 'spvbaru',
            Role::Kasir->value => 'kasirbaru',
            Role::Kitchen->value => 'kitchenbaru',
            Role::Bar->value => 'baru',
        ];

        foreach ($roles as $role => $username) {
            $this->actingAs($this->owner)
                ->post(route('cashiers.store'), $this->staffPayload($role, $username))
                ->assertRedirect();
        }

        foreach ($roles as $role => $username) {
            $account = User::where('username', $username)->firstOrFail();
            $this->assertSame($role, $account->role->value);
            $this->assertTrue(Hash::check('rahasia123', $account->password));
            $this->assertTrue($account->verifyPin('482615'));
        }
    }

    public function test_owner_tidak_bisa_membuat_akun_owner(): void
    {
        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), $this->staffPayload('owner', 'ownerbaru'))
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['username' => 'ownerbaru']);
    }

    public function test_super_admin_bisa_membuat_akun_owner_dengan_pin(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('cashiers.store'), $this->staffPayload('owner', 'ownerbaru'))
            ->assertRedirect();

        $owner = User::where('username', 'ownerbaru')->firstOrFail();
        $this->assertSame(Role::Owner, $owner->role);
        $this->assertTrue($owner->verifyPin('482615'));
    }

    public function test_pin_wajib_valid_enam_digit_dan_tidak_mudah_ditebak(): void
    {
        foreach (['123456', '111111', '000000'] as $index => $pin) {
            $this->actingAs($this->owner)
                ->post(route('cashiers.store'), $this->staffPayload('kasir', 'kasirlemah'.$index, [
                    'pin' => $pin,
                    'pin_confirmation' => $pin,
                ]))
                ->assertSessionHasErrors('pin');
        }

        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), $this->staffPayload('kasir', 'kasirpendek', [
                'pin' => '12345',
                'pin_confirmation' => '12345',
            ]))
            ->assertSessionHasErrors('pin');

        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), $this->staffPayload('kasir', 'kasirbeda', [
                'pin' => '482615',
                'pin_confirmation' => '739104',
            ]))
            ->assertSessionHasErrors('pin');

        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), $this->staffPayload('kasir', 'kasirvalid', [
                'pin' => '482615',
                'pin_confirmation' => '482615',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::where('username', 'kasirvalid')->firstOrFail()->verifyPin('482615'));
    }

    public function test_owner_bisa_reset_pin_staff(): void
    {
        $account = User::create([
            'name' => 'Kasir Lama',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $account), [
                'name' => 'Kasir Lama',
                'username' => 'kasirlama',
                'role' => 'kasir',
                'password' => '',
                'pin' => '739104',
                'pin_confirmation' => '739104',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $account->refresh();
        $this->assertTrue($account->verifyPin('739104'));
        $this->assertFalse($account->verifyPin('482615'));
        $this->assertTrue(Hash::check('rahasia123', $account->password));
    }

    public function test_owner_tidak_melihat_super_admin_di_daftar_akun(): void
    {
        $this->actingAs($this->owner)
            ->get(route('cashiers.index'))
            ->assertOk()
            ->assertDontSee('superadmin')
            ->assertDontSee('Super Admin');
    }

    public function test_super_admin_mengelola_owner_tanpa_melihat_super_admin_lain(): void
    {
        User::create([
            'name' => 'Super Admin Lain',
            'username' => 'superadmin2',
            'password' => 'password123',
            'role' => 'super_admin',
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('cashiers.index'))
            ->assertOk()
            ->assertSee('owner')
            ->assertDontSee('superadmin2');
    }

    public function test_edit_tanpa_password_dan_pin_tidak_mengubah_kredensial(): void
    {
        $account = User::create([
            'name' => 'Kasir Lama',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $account), [
                'name' => 'Kasir Baru',
                'username' => 'kasirlama',
                'role' => 'kasir',
                'password' => '',
                'pin' => '',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $account->refresh();

        $this->assertSame('Kasir Baru', $account->name);
        $this->assertTrue(Hash::check('rahasia123', $account->password));
        $this->assertTrue($account->verifyPin('482615'));
    }

    public function test_owner_hanya_bisa_mengganti_password_dan_pin_sendiri(): void
    {
        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $this->owner), [
                'name' => 'Owner Baru',
                'username' => 'ownerbaru',
                'role' => 'owner',
                'is_active' => '1',
            ])
            ->assertNotFound();

        $this->assertSame('owner', $this->owner->fresh()->username);

        $this->actingAs($this->owner)
            ->put(route('account.password'), [
                'current_password' => 'password123',
                'password' => 'rahasia456',
                'password_confirmation' => 'rahasia456',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('rahasia456', $this->owner->fresh()->password));

        $this->actingAs($this->owner)
            ->put(route('account.pin'), [
                'current_password' => 'rahasia456',
                'pin' => '739104',
                'pin_confirmation' => '739104',
            ])
            ->assertRedirect();

        $this->assertTrue($this->owner->fresh()->verifyPin('739104'));
    }

    public function test_ganti_password_butuh_password_lama_yang_benar(): void
    {
        $this->actingAs($this->owner)
            ->put(route('account.password'), [
                'current_password' => 'salah',
                'password' => 'rahasia456',
                'password_confirmation' => 'rahasia456',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password123', $this->owner->fresh()->password));
    }

    public function test_toggle_dan_hapus_akun_staf(): void
    {
        $account = User::create([
            'name' => 'Kasir',
            'username' => 'kasirx',
            'password' => 'rahasia123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)->post(route('cashiers.toggle', $account))->assertRedirect();
        $this->assertFalse($account->fresh()->is_active);

        $this->actingAs($this->owner)->delete(route('cashiers.destroy', $account))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $account->id]);
    }

    public function test_kasir_tidak_bisa_akses_halaman_akun(): void
    {
        $kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasirz',
            'password' => 'rahasia123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'kasir',
        ]);

        $this->actingAs($kasir)->get(route('cashiers.index'))->assertForbidden();
    }
}
