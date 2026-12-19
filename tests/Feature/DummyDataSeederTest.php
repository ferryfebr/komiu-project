<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuItem;
use Database\Seeders\DummyDataSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DummyDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_dummy_seeder_menandai_menu_dan_bahan_dummy_terpisah_dari_menu_asli(): void
    {
        $this->seed(MenuSeeder::class);
        $this->seed(DummyDataSeeder::class);

        $this->assertSame(83, MenuItem::where('is_dummy', false)->count());
        $this->assertTrue(MenuItem::where('is_dummy', true)->count() >= 10);
        $this->assertDatabaseHas('menu_items', ['name' => 'Extra Shot', 'is_dummy' => true]);
        $this->assertDatabaseHas('menu_items', ['name' => 'Susu Almond', 'is_dummy' => true]);
        $this->assertSame(1, MenuItem::where('name', 'Kopi Kalcer')->where('is_dummy', false)->count());
        $this->assertTrue(Ingredient::where('is_dummy', true)->count() >= 5);
        $this->assertDatabaseHas('ingredients', ['name' => 'Susu UHT', 'station' => 'shared', 'is_dummy' => true]);
        $this->assertDatabaseHas('menu_discounts', ['type' => 'percent', 'value' => 20]);

        // MenuSeeder asli dijalankan ulang tidak boleh menghapus data dummy.
        $this->seed(MenuSeeder::class);
        $this->assertDatabaseHas('menu_items', ['name' => 'Extra Shot', 'is_dummy' => true]);
        $this->assertSame(83, MenuItem::where('is_dummy', false)->count());
        $this->assertSame(6, Category::where('is_active', true)->count());
    }
}
