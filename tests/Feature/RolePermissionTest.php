<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_matriks_permission_sesuai_config(): void
    {
        $map = config('permissions.map');

        $this->assertNotEmpty($map);

        foreach ($map as $permission => $roles) {
            foreach (Role::cases() as $role) {
                $user = new User(['role' => $role->value]);

                $this->assertSame(
                    in_array($role->value, $roles, true),
                    $user->hasPermission($permission),
                    "Permission {$permission} untuk peran {$role->value} tidak sesuai config."
                );
            }
        }
    }

    public function test_setiap_peran_hanya_membuka_halaman_miliknya(): void
    {
        $pages = [
            'menu.index' => ['menu.manage'],
            'ingredients.index' => ['ingredient.manage'],
            'stock.index' => ['stock.opname', 'stock.waste'],
            'modifiers.index' => ['modifier.manage'],
            'hpp.index' => ['hpp.view'],
            'activity.index' => ['activity.view'],
            'cashiers.index' => ['users.manage_staff', 'users.manage_owner'],
            'settings.index' => ['settings.manage'],
            'storage.index' => ['system.storage'],
            'printers.index' => ['printers.manage'],
        ];

        foreach (Role::cases() as $role) {
            $user = User::create([
                'name' => $role->label(),
                'username' => 'uji-'.$role->value,
                'password' => 'password123',
                'role' => $role->value,
            ]);

            $this->actingAs($user)->get(route('dashboard'))->assertOk();

            foreach ($pages as $route => $permissions) {
                $expected = $user->hasAnyPermission($permissions);

                $this->actingAs($user)
                    ->get(route($route))
                    ->assertStatus($expected ? 200 : 403);
            }
        }
    }

    public function test_owner_tidak_melihat_super_admin_di_filter_log(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'username' => 'owner-log',
            'password' => 'password123',
            'role' => 'owner',
        ]);

        User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin-log',
            'password' => 'password123',
            'role' => 'super_admin',
        ]);

        $this->actingAs($owner)
            ->get(route('activity.index'))
            ->assertOk()
            ->assertDontSee('superadmin-log');
    }

    public function test_spv_tidak_bisa_membuka_halaman_owner(): void
    {
        $spv = User::create([
            'name' => 'SPV',
            'username' => 'spv',
            'password' => 'password123',
            'role' => 'spv',
        ]);

        foreach (['activity.index', 'storage.index', 'settings.index'] as $route) {
            $this->actingAs($spv)->get(route($route))->assertForbidden();
        }

        $this->actingAs($spv)->get(route('menu.index'))->assertOk();
    }

    public function test_kasir_tidak_bisa_membuka_halaman_management(): void
    {
        $kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'role' => 'kasir',
        ]);

        foreach (['menu.index', 'activity.index', 'cashiers.index', 'settings.index', 'storage.index', 'printers.index'] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertForbidden();
        }
    }
}
