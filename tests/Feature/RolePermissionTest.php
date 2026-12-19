<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $username, string $role): User
    {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'password' => 'password123',
            'role' => $role,
        ]);
    }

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

    public function test_home_mengarahkan_setiap_peran_sesuai_tugasnya(): void
    {
        $expected = [
            Role::SuperAdmin->value => route('storage.index'),
            Role::Owner->value => route('dashboard'),
            Role::Spv->value => route('dashboard'),
            Role::Kasir->value => route('pos.index'),
            Role::Kitchen->value => route('inventory.index'),
            Role::Bar->value => route('inventory.index'),
        ];

        foreach ($expected as $role => $url) {
            $user = $this->makeUser('home-'.$role, $role);

            $this->actingAs($user)->get(route('home'))->assertRedirect($url);
        }
    }

    public function test_setiap_peran_hanya_membuka_halaman_miliknya(): void
    {
        $pages = [
            'dashboard' => ['reports.view'],
            'inventory.index' => ['inventory.use'],
            'menu.index' => ['menu.manage'],
            'discount.index' => ['discount.apply'],
            'ingredients.index' => ['ingredient.manage'],
            'stock.index' => ['stock.opname', 'stock.waste'],
            'purchase.index' => ['purchase.view'],
            'cash.index' => ['cash.view'],
            'modifiers.index' => ['modifier.manage'],
            'hpp.index' => ['hpp.view'],
            'activity.index' => ['activity.view'],
            'cashiers.index' => ['users.manage_staff', 'users.manage_owner'],
            'settings.index' => ['settings.manage'],
            'storage.index' => ['system.storage'],
            'printers.index' => ['printers.manage'],
            'printbridge.test' => ['printers.manage'],
        ];

        foreach (Role::cases() as $role) {
            $user = $this->makeUser('uji-'.$role->value, $role->value);

            foreach ($pages as $route => $permissions) {
                $expected = $user->hasAnyPermission($permissions);

                $this->actingAs($user)
                    ->get(route($route))
                    ->assertStatus($expected ? 200 : 403);
            }
        }
    }

    public function test_super_admin_terisolasi_dari_seluruh_area_bisnis(): void
    {
        $superAdmin = $this->makeUser('superadmin', Role::SuperAdmin->value);

        $this->actingAs($superAdmin)->get(route('storage.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('cashiers.index'))->assertOk();

        $forbidden = [
            'dashboard', 'inventory.index', 'pos.index', 'pos.next-number', 'orders.index',
            'orders.completed', 'shift.index', 'menu.index', 'ingredients.index', 'stock.index',
            'purchase.index', 'cash.index', 'discount.index',
            'modifiers.index', 'hpp.index', 'activity.index', 'settings.index', 'printers.index',
            'printbridge.test', 'print.rawbt.pull',
        ];

        foreach ($forbidden as $route) {
            $this->actingAs($superAdmin)->get(route($route))->assertForbidden();
        }
    }

    public function test_kitchen_dan_bar_hanya_membuka_inventory(): void
    {
        foreach ([Role::Kitchen->value, Role::Bar->value] as $role) {
            $user = $this->makeUser('staff-'.$role, $role);

            $this->actingAs($user)->get(route('inventory.index'))->assertOk();

            foreach (['dashboard', 'pos.index', 'orders.index', 'menu.index', 'discount.index', 'ingredients.index', 'purchase.index', 'cash.index', 'cashiers.index', 'activity.index', 'storage.index', 'settings.index', 'printers.index'] as $route) {
                $this->actingAs($user)->get(route($route))->assertForbidden();
            }
        }
    }

    public function test_owner_tidak_melihat_super_admin_di_filter_log(): void
    {
        $owner = $this->makeUser('owner-log', Role::Owner->value);
        $this->makeUser('superadmin-log', Role::SuperAdmin->value);

        $this->actingAs($owner)
            ->get(route('activity.index'))
            ->assertOk()
            ->assertDontSee('superadmin-log');
    }

    public function test_spv_tidak_bisa_membuka_halaman_owner(): void
    {
        $spv = $this->makeUser('spv', Role::Spv->value);

        foreach (['activity.index', 'storage.index', 'settings.index', 'printers.index', 'cashiers.index'] as $route) {
            $this->actingAs($spv)->get(route($route))->assertForbidden();
        }

        $this->actingAs($spv)->get(route('menu.index'))->assertOk();
        $this->actingAs($spv)->get(route('dashboard'))->assertOk();
    }

    public function test_kasir_tidak_bisa_membuka_halaman_management(): void
    {
        $kasir = $this->makeUser('kasir', Role::Kasir->value);

        foreach (['menu.index', 'activity.index', 'cashiers.index', 'settings.index', 'storage.index', 'printers.index', 'dashboard'] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertForbidden();
        }
    }
}
