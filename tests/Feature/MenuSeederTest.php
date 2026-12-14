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

    public function test_sambal_category_is_seeded_with_three_items_at_5000(): void
    {
        $this->seed(MenuSeeder::class);

        $category = Category::where('name', 'Sambal')->first();

        $this->assertNotNull($category);
        $this->assertSame(3, $category->sort_order);
        $this->assertTrue($category->is_active);

        $items = MenuItem::where('category_id', $category->id)->orderBy('name')->get();

        $this->assertSame(['Sambal Dadak', 'Sambal Matah', 'Sambal Terasi'], $items->pluck('name')->all());
        $this->assertSame([5000, 5000, 5000], $items->pluck('price')->all());
    }

    public function test_pos_menampilkan_sambal_sebagai_menu_terpisah(): void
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

        $sambal = collect($response->viewData('menu'))->firstWhere('name', 'Sambal');

        $this->assertNotNull($sambal);
        $this->assertEqualsCanonicalizing(
            ['Sambal Terasi', 'Sambal Dadak', 'Sambal Matah'],
            collect($sambal['items'])->pluck('name')->all()
        );
        $this->assertSame([5000, 5000, 5000], collect($sambal['items'])->pluck('price')->all());
    }
}