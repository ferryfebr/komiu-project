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

        $this->assertSame(6, Category::count());
        $this->assertSame(83, MenuItem::count());

        $expectedCounts = [
            'Minuman' => ['count' => 30, 'station' => 'bar'],
            'Bakery' => ['count' => 0, 'station' => 'bar'],
            'Additional' => ['count' => 0, 'station' => 'bar'],
            'Dessert' => ['count' => 3, 'station' => 'bar'],
            'Makanan Berat' => ['count' => 41, 'station' => 'kitchen'],
            'Cemilan' => ['count' => 9, 'station' => 'kitchen'],
        ];

        foreach ($expectedCounts as $categoryName => $expected) {
            $category = Category::where('name', $categoryName)->firstOrFail();

            $this->assertTrue($category->is_active);
            $this->assertSame($expected['station'], $category->station, $categoryName);
            $this->assertSame($expected['count'], $category->menuItems()->count(), $categoryName);
        }

        $drinks = Category::where('name', 'Minuman')->firstOrFail();
        $kalcer = MenuItem::where('category_id', $drinks->id)->where('name', 'Kopi Kalcer')->firstOrFail();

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

        $drinks = $menu->firstWhere('name', 'Minuman');
        $this->assertNotNull($drinks);
        $this->assertContains('Kopi Kalcer', collect($drinks['items'])->pluck('name')->all());
        $this->assertContains('Amer', collect($drinks['items'])->pluck('name')->all());

        $kitchen = $menu->firstWhere('name', 'Makanan Berat');
        $this->assertNotNull($kitchen);
        $this->assertContains('Nasi Goreng JKT', collect($kitchen['items'])->pluck('name')->all());

        $allNames = $menu->flatMap(fn ($category) => collect($category['items'])->pluck('name'))->all();

        $this->assertNotContains('Steak', $allNames);
        $this->assertNotContains('Air Mineral', $allNames);
        $this->assertNotContains('Chiken Teriyaki', $allNames);
    }
}
