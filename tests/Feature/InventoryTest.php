<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\MenuItem;
use App\Models\MenuItemModifierGroup;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\Recipe;
use App\Models\Shift;
use App\Models\User;
use App\Services\PrintFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private MenuItem $menu;

    private Ingredient $kopi;

    private Ingredient $susu;

    private Ingredient $gula;

    private ModifierGroup $gulaGroup;

    private ModifierGroup $extraGroup;

    private int $lessSugarId;

    private int $normalSugarId;

    private int $extraShotId;

    private Printer $printer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->printer = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1', 'chars_per_line' => 32]);

        $this->kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'role' => 'kasir',
        ]);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $category = Category::create(['name' => 'Coffee Signature']);
        $this->menu = MenuItem::create([
            'category_id' => $category->id,
            'name' => 'Es Kopi Susu',
            'price' => 20000,
            'hpp' => 5000,
        ]);

        $this->kopi = Ingredient::create([
            'name' => 'Kopi',
            'base_unit' => 'g',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'avg_cost_k' => 100000,
            'modifier_tag' => 'kopi',
        ]);
        $this->susu = Ingredient::create([
            'name' => 'Susu',
            'base_unit' => 'ml',
            'pack_size' => 1000,
            'stock_qty' => 5000,
            'avg_cost_k' => 18000,
            'modifier_tag' => 'susu',
        ]);
        $this->gula = Ingredient::create([
            'name' => 'Gula Aren',
            'base_unit' => 'g',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'avg_cost_k' => 20000,
            'modifier_tag' => 'gula',
        ]);

        $recipe = Recipe::create(['menu_item_id' => $this->menu->id]);
        $recipe->items()->create(['ingredient_id' => $this->kopi->id, 'qty' => 18]);
        $recipe->items()->create(['ingredient_id' => $this->susu->id, 'qty' => 100]);
        $recipe->items()->create(['ingredient_id' => $this->gula->id, 'qty' => 20]);

        $this->gulaGroup = ModifierGroup::create([
            'name' => 'Gula',
            'selection' => 'single',
            'is_required' => true,
            'sort_order' => 1,
        ]);
        $normal = $this->gulaGroup->options()->create([
            'name' => 'Normal',
            'short_label' => 'NORMAL',
            'price_delta' => 0,
            'is_default' => true,
            'sort_order' => 1,
        ]);
        $normal->effects()->create(['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 100]);
        $less = $this->gulaGroup->options()->create([
            'name' => 'Less Sugar',
            'short_label' => 'LESS SUGAR',
            'price_delta' => 0,
            'sort_order' => 2,
        ]);
        $less->effects()->create(['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 50]);
        $noSugar = $this->gulaGroup->options()->create([
            'name' => 'No Sugar',
            'short_label' => 'NO SUGAR',
            'price_delta' => 0,
            'sort_order' => 3,
        ]);
        $noSugar->effects()->create(['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 0]);

        $this->extraGroup = ModifierGroup::create([
            'name' => 'Extra',
            'selection' => 'multi',
            'is_required' => false,
            'max_select' => 2,
            'sort_order' => 2,
        ]);
        $extra = $this->extraGroup->options()->create([
            'name' => 'Extra Shot',
            'short_label' => 'EXTRA SHOT',
            'price_delta' => 5000,
            'sort_order' => 1,
        ]);
        $extra->effects()->create(['mode' => 'add', 'target_ingredient_id' => $this->kopi->id, 'value' => 18]);

        MenuItemModifierGroup::create([
            'menu_item_id' => $this->menu->id,
            'group_id' => $this->gulaGroup->id,
            'sort_order' => 1,
        ]);
        MenuItemModifierGroup::create([
            'menu_item_id' => $this->menu->id,
            'group_id' => $this->extraGroup->id,
            'sort_order' => 2,
        ]);

        $this->lessSugarId = $less->id;
        $this->normalSugarId = $normal->id;
        $this->extraShotId = $extra->id;
    }

    public function test_penjualan_mengurangi_bahan_sesuai_resep_dan_efek_modifier(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 2,
                'option_ids' => [$this->lessSugarId, $this->extraShotId],
            ]],
        ]);

        $response->assertOk()->assertJsonPath('total', 50000);

        $item = OrderItem::firstOrFail();
        $this->assertSame(25000, $item->unit_price);
        $this->assertSame([
            ['ingredient_id' => $this->kopi->id, 'qty_per_unit' => 36],
            ['ingredient_id' => $this->susu->id, 'qty_per_unit' => 100],
            ['ingredient_id' => $this->gula->id, 'qty_per_unit' => 10],
        ], $item->consumption);
        $this->assertSame(2, $item->modifiers()->count());

        $this->assertSame(928, $this->kopi->fresh()->stock_qty);
        $this->assertSame(4800, $this->susu->fresh()->stock_qty);
        $this->assertSame(980, $this->gula->fresh()->stock_qty);

        $this->assertSame(3, IngredientMovement::where('type', 'sale')->count());
    }

    public function test_void_mengembalikan_stok_dari_snapshot_bukan_resep_terbaru(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-2',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->lessSugarId],
            ]],
        ])->assertOk();

        $order = Order::firstOrFail();
        $this->assertSame(990, $this->gula->fresh()->stock_qty);

        Recipe::where('menu_item_id', $this->menu->id)
            ->firstOrFail()
            ->items()
            ->where('ingredient_id', $this->gula->id)
            ->update(['qty' => 100]);

        $this->actingAs($this->kasir)
            ->post(route('orders.void', $order), ['reason' => 'Salah input'])
            ->assertRedirect();

        $this->assertSame(1000, $this->gula->fresh()->stock_qty);
        $this->assertDatabaseHas('ingredient_movements', [
            'ingredient_id' => $this->gula->id,
            'type' => 'void_return',
            'qty_delta' => 10,
        ]);
    }

    public function test_edit_qty_parsial_mengembalikan_stok_proporsional(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-3',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 2,
                'option_ids' => [$this->lessSugarId],
            ]],
        ])->assertOk();

        $order = Order::firstOrFail();
        $item = OrderItem::firstOrFail();

        $this->assertSame(980, $this->gula->fresh()->stock_qty);

        $this->actingAs($this->kasir)->putJson('/pos/order/'.$order->id, [
            'items' => [[
                'id' => $item->id,
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->lessSugarId],
            ]],
        ])->assertOk();

        $this->assertSame(1, $item->fresh()->qty);
        $this->assertSame(990, $this->gula->fresh()->stock_qty);
    }

    public function test_harga_modifier_tidak_bisa_dipalsukan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-4',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->extraShotId],
                'unit_price' => 1,
                'price_delta' => -999999,
            ]],
        ])->assertOk()->assertJsonPath('total', 25000);

        $this->assertSame(25000, OrderItem::firstOrFail()->unit_price);
    }

    public function test_opsi_dari_grup_lain_ditolak(): void
    {
        $otherGroup = ModifierGroup::create([
            'name' => 'Topping',
            'selection' => 'single',
        ]);
        $otherOption = $otherGroup->options()->create([
            'name' => 'Boba',
            'short_label' => 'BOBA',
            'price_delta' => 3000,
        ]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-5',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$otherOption->id],
            ]],
        ])->assertStatus(422);

        $this->assertSame(0, Order::count());
    }

    public function test_stok_minus_tidak_menggagalkan_penjualan(): void
    {
        $this->gula->update(['stock_qty' => 0]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-6',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->lessSugarId],
            ]],
        ])->assertOk();

        $this->assertSame(-10, $this->gula->fresh()->stock_qty);
    }

    public function test_menu_tidak_boleh_memakai_stok_menu_dan_resep_sekaligus(): void
    {
        $this->menu->update(['track_stock' => true, 'stock_qty' => 10]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-7',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->menu->id, 'qty' => 1]],
        ])->assertStatus(422);
    }

    public function test_perubahan_opsi_pada_baris_lama_menyesuaikan_stok_dan_snapshot(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-8',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->lessSugarId],
            ]],
        ])->assertOk();

        $order = Order::firstOrFail();
        $item = OrderItem::firstOrFail();

        $this->assertSame(990, $this->gula->fresh()->stock_qty);

        $this->actingAs($this->kasir)->putJson('/pos/order/'.$order->id, [
            'items' => [[
                'id' => $item->id,
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->normalSugarId],
            ]],
        ])->assertOk();

        $this->assertSame(980, $this->gula->fresh()->stock_qty);
        $this->assertSame(20, collect($item->fresh()->consumption)->firstWhere('ingredient_id', $this->gula->id)['qty_per_unit']);
        $this->assertSame($this->normalSugarId, $item->modifiers()->firstOrFail()->option_id);
    }

    public function test_tiket_bar_dan_struk_menampilkan_modifier(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'inventory-9',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'qty' => 1,
                'option_ids' => [$this->lessSugarId, $this->extraShotId],
            ]],
        ])->assertOk();

        $order = Order::with(['items.modifiers.option', 'cashier', 'payments'])->firstOrFail();

        $kitchen = base64_decode(PrintFormatter::for($this->printer)->kitchen($order, $order->items));
        $receipt = base64_decode(PrintFormatter::for($this->printer)->receipt($order, $order->items, $order->payments));

        $this->assertStringContainsString('LESS SUGAR', $kitchen);
        $this->assertStringContainsString('EXTRA SHOT', $kitchen);
        $this->assertStringNotContainsString('NORMAL', $kitchen);
        $this->assertStringContainsString('EXTRA SHOT 5.000', $receipt);
    }

    public function test_ingredient_movement_tidak_bisa_diubah_atau_dihapus(): void
    {
        $movement = IngredientMovement::create([
            'ingredient_id' => $this->gula->id,
            'type' => 'adjustment',
            'qty_delta' => -10,
            'stock_after' => 990,
            'user_id' => $this->kasir->id,
        ]);

        $movement->qty_delta = -999;
        $this->assertFalse($movement->save());

        $this->assertSame(-10, $movement->fresh()->qty_delta);

        $this->assertFalse($movement->delete());
        $this->assertDatabaseHas('ingredient_movements', ['id' => $movement->id]);
    }
}
