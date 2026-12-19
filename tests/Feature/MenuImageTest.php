<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuImageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);
        $this->category = Category::create(['name' => 'Minuman', 'station' => 'bar', 'is_active' => true]);
    }

    public function test_owner_mengunggah_gambar_menu_dan_otomatis_dikompres(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Kopi Fotogenik',
            'price' => 25000,
            'image' => UploadedFile::fake()->image('kopi.jpg', 1600, 1200),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Kopi Fotogenik')->firstOrFail();

        $this->assertNotNull($item->image_path);
        $this->assertStringStartsWith('menu/', $item->image_path);
        $this->assertContains(pathinfo($item->image_path, PATHINFO_EXTENSION), ['webp', 'jpg']);
        Storage::disk('public')->assertExists($item->image_path);

        $binary = (string) Storage::disk('public')->get($item->image_path);
        $size = getimagesizefromstring($binary);

        $this->assertNotFalse($size);
        $this->assertSame(600, $size[0]);
        $this->assertSame(450, $size[1]);
        $this->assertLessThan(120 * 1024, strlen($binary));

        $this->assertNotNull($item->imageUrl());
        $this->actingAs($this->kasir)->get(route('menu.image', $item))->assertOk();
    }

    public function test_upload_gambar_lebih_dari_4mb_tetap_dikompres_kecil(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Menu Foto Besar',
            'price' => 30000,
            'image' => UploadedFile::fake()->image('besar.jpg', 2400, 1800)->size(5000),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Menu Foto Besar')->firstOrFail();
        $binary = (string) Storage::disk('public')->get($item->image_path);
        $size = getimagesizefromstring($binary);

        $this->assertSame(600, $size[0]);
        $this->assertSame(450, $size[1]);
        $this->assertLessThan(120 * 1024, strlen($binary));
    }

    public function test_ganti_gambar_menghapus_file_lama_dan_remove_image_menghapus_file(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Menu Berganti',
            'price' => 20000,
            'image' => UploadedFile::fake()->image('lama.jpg', 900, 900),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Menu Berganti')->firstOrFail();
        $oldPath = $item->image_path;

        $this->actingAs($this->owner)->put(route('menu.update', $item), [
            'category_id' => $this->category->id,
            'name' => 'Menu Berganti',
            'price' => 20000,
            'image' => UploadedFile::fake()->image('baru.png', 1200, 800),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertNotSame($oldPath, $item->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($item->image_path);

        $newPath = $item->image_path;

        $this->actingAs($this->owner)->put(route('menu.update', $item), [
            'category_id' => $this->category->id,
            'name' => 'Menu Berganti',
            'price' => 20000,
            'remove_image' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertNull($item->image_path);
        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_hapus_menu_menghapus_file_gambar_dan_file_bukan_gambar_ditolak(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Menu Dihapus',
            'price' => 15000,
            'image' => UploadedFile::fake()->image('hapus.jpg', 700, 700),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = MenuItem::where('name', 'Menu Dihapus')->firstOrFail();
        $path = $item->image_path;

        $this->actingAs($this->owner)->delete(route('menu.destroy', $item))->assertRedirect();
        Storage::disk('public')->assertMissing($path);

        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Menu PDF',
            'price' => 15000,
            'image' => UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('menu_items', ['name' => 'Menu PDF']);
    }

    public function test_pos_menampilkan_url_gambar_menu(): void
    {
        $this->actingAs($this->owner)->post(route('menu.item'), [
            'category_id' => $this->category->id,
            'name' => 'Menu POS Foto',
            'price' => 22000,
            'image' => UploadedFile::fake()->image('pos.jpg', 1000, 1000),
        ])->assertRedirect()->assertSessionHasNoErrors();

        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);

        $response = $this->actingAs($this->kasir)->get('/pos')->assertOk();
        $menu = collect($response->viewData('menu'));
        $item = collect($menu->firstWhere('name', 'Minuman')['items'])->firstWhere('name', 'Menu POS Foto');

        $this->assertNotNull($item);
        $this->assertNotNull($item['image_url']);
    }
}
