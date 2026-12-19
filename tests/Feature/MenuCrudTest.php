<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);
        $this->category = Category::create(['name' => 'Makanan', 'is_active' => true]);
    }

    public function test_owner_membuat_kategori(): void
    {
        $this->actingAs($this->owner)
            ->post(route('menu.category'), ['name' => 'Snack', 'sort_order' => 2])
            ->assertRedirect();

        $this->assertDatabaseHas('categories', ['name' => 'Snack']);
    }

    public function test_station_kategori_tersimpan_dan_default_kitchen(): void
    {
        $this->actingAs($this->owner)
            ->post(route('menu.category'), ['name' => 'Minuman', 'station' => 'bar', 'sort_order' => 1])
            ->assertRedirect();

        $this->assertDatabaseHas('categories', ['name' => 'Minuman', 'station' => 'bar']);

        $this->actingAs($this->owner)
            ->post(route('menu.category'), ['name' => 'Cemilan'])
            ->assertRedirect();

        $this->assertDatabaseHas('categories', ['name' => 'Cemilan', 'station' => 'kitchen']);

        $category = Category::where('name', 'Minuman')->firstOrFail();

        $this->actingAs($this->owner)
            ->put(route('menu.category.update', $category), ['name' => 'Minuman', 'station' => 'kitchen'])
            ->assertRedirect();

        $this->assertSame('kitchen', $category->fresh()->station);
    }

    public function test_owner_membuat_menu_dengan_varian(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Ayam Goreng',
            'price' => 40000,
            'variants' => [
                ['name' => 'Sambal Terasi', 'price' => 40000],
                ['name' => 'Sambal Matah', 'price' => 42000],
            ],
        ])->assertRedirect();

        $item = MenuItem::where('name', 'Ayam Goreng')->firstOrFail();

        $this->assertSame(2, $item->variants()->count());
    }

    public function test_owner_membuat_menu_tanpa_varian(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Kopi Susu',
            'price' => 18000,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Kopi Susu')->firstOrFail();

        $this->assertSame(0, $item->variants()->count());
    }

    public function test_baris_varian_kosong_diabaikan_saat_membuat_menu(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Teh Manis',
            'price' => 8000,
            'variants' => [
                ['name' => '', 'price' => '', 'hpp' => ''],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Teh Manis')->firstOrFail();

        $this->assertSame(0, $item->variants()->count());
    }

    public function test_update_menu_menyinkronkan_varian(): void
    {
        $item = MenuItem::create([
            'category_id' => $this->category->id,
            'name' => 'Ayam',
            'price' => 30000,
            'is_available' => true,
        ]);
        $keep = $item->variants()->create(['name' => 'Sambal Terasi', 'price' => 30000, 'is_available' => true]);
        $drop = $item->variants()->create(['name' => 'Sambal Dadak', 'price' => 30000, 'is_available' => true]);

        $this->actingAs($this->owner)->put(route('menu.update', $item), [
            'variants_managed' => '1',
            'category_id' => $this->category->id,
            'name' => 'Ayam Baru',
            'price' => 35000,
            'variants' => [
                ['id' => $keep->id, 'name' => 'Sambal Terasi', 'price' => 36000],
                ['name' => 'Sambal Matah', 'price' => 37000],
            ],
        ])->assertRedirect();

        $item->refresh();

        $this->assertSame('Ayam Baru', $item->name);
        $this->assertSame(35000, $item->price);
        $this->assertDatabaseMissing('menu_item_variants', ['id' => $drop->id]);
        $this->assertDatabaseHas('menu_item_variants', ['id' => $keep->id, 'price' => 36000]);
        $this->assertDatabaseHas('menu_item_variants', ['menu_item_id' => $item->id, 'name' => 'Sambal Matah', 'price' => 37000]);
    }

    public function test_toggle_ketersediaan_menu(): void
    {
        $item = MenuItem::create(['category_id' => $this->category->id, 'name' => 'Wafel', 'price' => 45000, 'is_available' => true]);

        $this->actingAs($this->owner)->post(route('menu.toggle', $item))->assertRedirect();

        $this->assertFalse($item->fresh()->is_available);
    }

    public function test_kategori_dengan_menu_tidak_bisa_dihapus(): void
    {
        MenuItem::create(['category_id' => $this->category->id, 'name' => 'Wafel', 'price' => 45000]);

        $this->actingAs($this->owner)
            ->delete(route('menu.category.destroy', $this->category))
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('categories', ['id' => $this->category->id, 'deleted_at' => null]);
    }

    public function test_kategori_kosong_bisa_dihapus(): void
    {
        $empty = Category::create(['name' => 'Kosong', 'is_active' => true]);

        $this->actingAs($this->owner)
            ->delete(route('menu.category.destroy', $empty))
            ->assertRedirect();

        $this->assertSoftDeleted('categories', ['id' => $empty->id]);
    }

    public function test_kasir_tidak_bisa_akses_menu(): void
    {
        $this->actingAs($this->kasir)->get(route('menu.index'))->assertForbidden();
    }
}
