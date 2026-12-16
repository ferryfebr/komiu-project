<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_seeder_mengikuti_daftar_menu_komiu(): void
    {
        $this->seed(MenuSeeder::class);

        $this->assertSame(10, Category::count());
        $this->assertSame(83, MenuItem::count());

        $expectedCounts = [
            'Coffee Signature' => 11,
            'Black & White Based' => 4,
            'Non Coffee & Tea Series' => 11,
            'Mocktail' => 4,
            'Nasi Goreng Series' => 8,
            'Mie Series' => 13,
            'Rice Bowl' => 8,
            'Menu Sharing' => 12,
            'Junks Food' => 6,
            'Snacks' => 6,
        ];

        foreach ($expectedCounts as $categoryName => $count) {
            $category = Category::where('name', $categoryName)->firstOrFail();

            $this->assertTrue($category->is_active);
            $this->assertSame($count, $category->menuItems()->count(), $categoryName);
        }

        $coffee = Category::where('name', 'Coffee Signature')->firstOrFail();
        $kalcer = MenuItem::where('category_id', $coffee->id)->where('name', 'Kopi Kalcer')->firstOrFail();

        $this->assertSame(27000, $kalcer->price);
        $this->assertSame(1, $kalcer->sort_order);

        $this->assertDatabaseMissing('menu_items', ['name' => 'Steak']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Teh Pucuk']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Rokok']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Chiken Teriyaki']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Ayam Balado']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Nasgor Kepompong']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Sweet Egg']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Air Mineral']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Nasi Putih']);
        $this->assertDatabaseMissing('menu_items', ['name' => 'Kangkung Cah']);
        $this->assertFalse(Category::where('name', 'Sushi Series')->exists());
    }

    public function test_varian_hot_ice_hanya_untuk_menu_yang_tercantum(): void
    {
        $this->seed(MenuSeeder::class);

        foreach ([
            ['Amer', 21000],
            ['Latte', 23000],
            ['Capuccino', 23000],
            ['Choba', 22000],
            ['Maba', 27000],
        ] as [$name, $price]) {
            $item = MenuItem::where('name', $name)->firstOrFail();
            $variants = $item->variants()->orderBy('name')->get();

            $this->assertSame(['Hot', 'Ice'], $variants->pluck('name')->all(), $name);
            $this->assertSame([$price, $price], $variants->pluck('price')->all(), $name);
        }

        foreach (['Magic', 'Chore', 'Pisang Goreng'] as $name) {
            $item = MenuItem::where('name', $name)->firstOrFail();

            $this->assertSame(0, $item->variants()->count(), $name);
        }
    }

    public function test_pos_menampilkan_menu_komiu(): void
    {
        $this->seed(MenuSeeder::class);

        $kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir-test',
            'password' => 'password123',
            'role' => 'kasir',
        ]);
        Shift::create(['user_id' => $kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);

        $response = $this->actingAs($kasir)->get('/pos');

        $response->assertOk();

        $menu = collect($response->viewData('menu'));

        $coffee = $menu->firstWhere('name', 'Coffee Signature');
        $this->assertNotNull($coffee);
        $this->assertContains('Kopi Kalcer', collect($coffee['items'])->pluck('name')->all());

        $blackWhite = $menu->firstWhere('name', 'Black & White Based');
        $this->assertNotNull($blackWhite);
        $this->assertContains('Amer', collect($blackWhite['items'])->pluck('name')->all());

        $allNames = $menu->flatMap(fn ($category) => collect($category['items'])->pluck('name'))->all();

        $this->assertNotContains('Steak', $allNames);
        $this->assertNotContains('Air Mineral', $allNames);
        $this->assertNotContains('Chiken Teriyaki', $allNames);
    }
}
