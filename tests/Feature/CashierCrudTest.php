<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CashierCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'role' => 'owner',
        ]);
    }

    public function test_owner_bisa_membuat_akun_kasir(): void
    {
        $this->withoutExceptionHandling();
        $this->actingAs($this->owner)
            ->post(route('cashiers.store'), [
                'name' => 'Kasir Baru',
                'username' => 'kasirbaru',
                'password' => 'rahasia123',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $cashier = User::where('username', 'kasirbaru')->first();

        $this->assertNotNull($cashier);
        $this->assertSame('kasir', $cashier->role);
        $this->assertTrue($cashier->is_active);
        $this->assertTrue(Hash::check('rahasia123', $cashier->password));
    }

    public function test_edit_tanpa_password_tidak_mengubah_password(): void
    {
        $cashier = User::create([
            'name' => 'Kasir Lama',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $cashier), [
                'name' => 'Kasir Baru',
                'username' => 'kasirlama',
                'password' => '',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $cashier->refresh();

        $this->assertSame('Kasir Baru', $cashier->name);
        $this->assertTrue(Hash::check('rahasia123', $cashier->password));
    }

    public function test_owner_bisa_mengubah_username_dan_password_sendiri(): void
    {
        $this->actingAs($this->owner)
            ->get(route('cashiers.index'))
            ->assertOk()
            ->assertSee('Manajemen akun');

        $this->actingAs($this->owner)
            ->put(route('cashiers.owner.update'), [
                'username' => 'ownerbaru',
                'password' => 'rahasia456',
            ])
            ->assertRedirect();

        $this->owner->refresh();

        $this->assertSame('ownerbaru', $this->owner->username);
        $this->assertTrue(Hash::check('rahasia456', $this->owner->password));

        $this->actingAs($this->owner)
            ->put(route('cashiers.owner.update'), [
                'username' => 'ownerbaru',
                'password' => '',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('rahasia456', $this->owner->fresh()->password));
    }

    public function test_password_owner_baru_langsung_bisa_dipakai_login(): void
    {
        $this->actingAs($this->owner)
            ->put(route('cashiers.owner.update'), [
                'username' => 'ownerlogin',
                'password' => 'passwordbaru',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login'), ['username' => 'ownerlogin', 'password' => 'passwordbaru'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->owner->fresh());

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->from(route('login'))
            ->post(route('login'), ['username' => 'ownerlogin', 'password' => 'password123'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_password_kasir_baru_langsung_bisa_dipakai_login(): void
    {
        $cashier = User::create([
            'name' => 'Kasir Password',
            'username' => 'kasirpw',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.update', $cashier), [
                'name' => 'Kasir Password',
                'username' => 'kasirpwbaru',
                'password' => 'passwordbaru',
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login'), ['username' => 'kasirpwbaru', 'password' => 'passwordbaru'])
            ->assertRedirect(route('pos.index'));

        $this->assertAuthenticatedAs($cashier->fresh());
    }

    public function test_toggle_dan_hapus_akun_kasir(): void
    {
        $cashier = User::create([
            'name' => 'Kasir',
            'username' => 'kasirx',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)->post(route('cashiers.toggle', $cashier))->assertRedirect();
        $this->assertFalse($cashier->fresh()->is_active);

        $this->actingAs($this->owner)->delete(route('cashiers.destroy', $cashier))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $cashier->id]);
    }

    public function test_update_owner_menolak_username_terpakai_dan_password_pendek(): void
    {
        User::create([
            'name' => 'Kasir',
            'username' => 'kasirlama',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($this->owner)
            ->put(route('cashiers.owner.update'), [
                'username' => 'kasirlama',
                'password' => '',
            ])
            ->assertSessionHasErrors('username');

        $this->actingAs($this->owner)
            ->put(route('cashiers.owner.update'), [
                'username' => 'owner',
                'password' => 'pendek',
            ])
            ->assertSessionHasErrors('password');

        $this->assertSame('owner', $this->owner->fresh()->username);
    }

    public function test_kasir_tidak_bisa_mengubah_akun_owner(): void
    {
        $cashier = User::create([
            'name' => 'Kasir',
            'username' => 'kasirq',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($cashier)
            ->put(route('cashiers.owner.update'), [
                'username' => 'diambilalih',
                'password' => 'rahasia456',
            ])
            ->assertForbidden();
    }

    public function test_kasir_tidak_bisa_akses_halaman_akun_kasir(): void
    {
        $cashier = User::create([
            'name' => 'Kasir',
            'username' => 'kasirz',
            'password' => 'rahasia123',
            'role' => 'kasir',
        ]);

        $this->actingAs($cashier)->get(route('cashiers.index'))->assertForbidden();
    }
}
