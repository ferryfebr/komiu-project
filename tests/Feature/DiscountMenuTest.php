<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuDiscount;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $spv;

    private User $kasir;

    private MenuItem $food;

    private MenuItem $drink;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11', 'paper_width_mm' => 58]);

        $foodCategory = Category::create(['name' => 'Makanan Berat', 'station' => 'kitchen']);
        $drinkCategory = Category::create(['name' => 'Minuman', 'station' => 'bar']);

        $this->food = MenuItem::create(['category_id' => $foodCategory->id, 'name' => 'Nasi Goreng', 'price' => 30000]);
        $this->drink = MenuItem::create(['category_id' => $drinkCategory->id, 'name' => 'Kopi Susu', 'price' => 20000]);
        $this->drink->variants()->create(['name' => 'Ice', 'price' => 25000, 'is_available' => true]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->spv = User::create(['name' => 'SPV', 'username' => 'spv', 'password' => 'password123', 'role' => 'spv']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        foreach ([$this->owner, $this->spv, $this->kasir] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    public function test_halaman_diskon_hanya_owner_dan_spv_dan_dikelompokkan_per_kategori(): void
    {
        $this->actingAs($this->owner)->get(route('discount.index'))
            ->assertOk()->assertSee('Diskon Menu')->assertSee('Makanan Berat')->assertSee('Minuman');
        $this->actingAs($this->spv)->get(route('discount.index'))->assertOk();
        $this->actingAs($this->kasir)->get(route('discount.index'))->assertForbidden();
    }

    public function test_owner_mengatur_diskon_persen_dan_nominal_menu(): void
    {
        $this->actingAs($this->owner)->put(route('discount.update', $this->food), [
            'discount_type' => 'percent',
            'discount_value' => 10,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_discounts', ['menu_item_id' => $this->food->id, 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        $this->actingAs($this->spv)->put(route('discount.update', $this->drink), [
            'discount_type' => 'nominal',
            'discount_value' => 4000,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_discounts', ['menu_item_id' => $this->drink->id, 'type' => 'nominal', 'value' => 4000]);

        $this->actingAs($this->kasir)->put(route('discount.update', $this->food), [
            'discount_type' => 'percent', 'discount_value' => 50,
        ])->assertForbidden();
    }

    public function test_validasi_diskon_dan_menghapus_diskon(): void
    {
        $this->actingAs($this->owner)->put(route('discount.update', $this->food), [
            'discount_type' => 'percent', 'discount_value' => 120,
        ])->assertSessionHasErrors('discount_value');

        $this->actingAs($this->owner)->put(route('discount.update', $this->food), [
            'discount_type' => 'nominal', 'discount_value' => 40000,
        ])->assertSessionHasErrors('discount_value');

        MenuDiscount::create(['menu_item_id' => $this->food->id, 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        $this->actingAs($this->owner)->put(route('discount.update', $this->food), [
            'discount_type' => '', 'discount_value' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('menu_discounts', ['menu_item_id' => $this->food->id]);
    }

    public function test_harga_diskon_otomatis_dipakai_di_kasir_termasuk_varian(): void
    {
        MenuDiscount::create(['menu_item_id' => $this->food->id, 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        MenuDiscount::create(['menu_item_id' => $this->drink->id, 'type' => 'nominal', 'value' => 4000, 'is_active' => true]);

        $variant = $this->drink->variants()->firstOrFail();

        $response = $this->actingAs($this->kasir)->get('/pos')->assertOk();
        $menu = collect($response->viewData('menu'));
        $foodData = collect($menu->firstWhere('name', 'Makanan Berat')['items'])->firstWhere('name', 'Nasi Goreng');
        $drinkData = collect($menu->firstWhere('name', 'Minuman')['items'])->firstWhere('name', 'Kopi Susu');

        $this->assertSame(27000, $foodData['price']);
        $this->assertSame(30000, $foodData['original_price']);
        $this->assertSame(16000, $drinkData['price']);
        $this->assertSame(20000, $drinkData['original_price']);
        $this->assertSame(21000, $drinkData['variants'][0]['price']);
        $this->assertSame(25000, $drinkData['variants'][0]['original_price']);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'menu-disc-'.uniqid(),
            'type' => 'dine-in',
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 1],
                ['menu_item_id' => $this->drink->id, 'variant_id' => $variant->id, 'qty' => 1],
            ],
        ])->assertOk()->assertJsonPath('total', 48000);

        $this->assertDatabaseHas('order_items', ['menu_item_id' => $this->food->id, 'unit_price' => 27000]);
        $this->assertDatabaseHas('order_items', ['menu_item_id' => $this->drink->id, 'unit_price' => 21000]);
    }

    public function test_diskon_nonaktif_tidak_mempengaruhi_harga(): void
    {
        MenuDiscount::create(['menu_item_id' => $this->food->id, 'type' => 'percent', 'value' => 50, 'is_active' => false]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'menu-disc-off-'.uniqid(),
            'type' => 'dine-in',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('total', 30000);
    }
}
