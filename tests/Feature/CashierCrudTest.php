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
            'role' => 'owner',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin',
            'password' => 'password123',
            'role' => 'super_admin',
        ]);
    }

    public function test_owner_bisa_membuat_akun_spv_dan_kasir(): void
    {
        foreach ([Role::Spv->value => 'spvbaru', Role::Kasir->value => 'kasirbaru'] as $role => $username) {
            $this->actingAs($this->owner)
                ->post(route('cashiers.store'), [
                    'name' => 'Akun '.$role,
                    'username' => $username,
                    'password' => 'rahasia123',
                    'role' => $role,
                    'is_active' => '1',
                ])
                ->assertRedirect();
        }

        $spv = User::where('username', 'spvbaru')->firstOrFail();
        $kasir = User::where('username', 'kasirbaru')->firstOrFail();

        $this->assertSame(Role::Spv, $spv->role);
        $this->assertSame(Role::Kasir, $kasir->role);
        $this->assertTrue(Hash::check('rahasia123', $kasir->password));
    }

    public function test_owner_tidak_bisa_membuat_akun_owner(): void
    {
        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), [
                'name' => 'Owner Baru',
                'username' => 'ownerbaru',
                'password' => 'rahasia123',
                'role' => 'owner',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['username' => 'ownerbaru']);
    }

    public function test_super_admin_bisa_membuat_akun_owner(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('cashiers.store'), [
                'name' => 'Owner Baru',
                'username' => 'ownerbaru',
                'password' => 'rahasia123',
                'role' => 'owner',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(Role::Owner, User::where('username', 'ownerbaru')->firstOrFail()->role);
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

    public function test_edit_tanpa_password_tidak_mengubah_password(): void
    {
        $account = User::create([
            'name' => 'Kasir Lama',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $account), [
                'name' => 'Kasir Baru',
                'username' => 'kasirlama',
                'role' => 'kasir',
                'password' => '',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $account->refresh();

        $this->assertSame('Kasir Baru', $account->name);
        $this->assertTrue(Hash::check('rahasia123', $account->password));
    }

    public function test_owner_hanya_bisa_mengganti_password_sendiri(): void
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
            'role' => 'kasir',
        ]);

        $this->actingAs($kasir)->get(route('cashiers.index'))->assertForbidden();
    }
}
