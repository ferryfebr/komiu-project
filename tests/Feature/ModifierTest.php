<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuItemModifierGroup;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\Recipe;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModifierTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private MenuItem $latte;

    private MenuItem $americano;

    private int $hotId;

    private int $iceId;

    private Ingredient $susu;

    private Ingredient $oat;

    private Ingredient $gula;

    private int $oatOptionId;

    private int $normalSugarId;

    private int $bobaId;

    private int $jellyId;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1']);

        $this->kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'role' => 'kasir',
        ]);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $category = Category::create(['name' => 'Black & White Based']);

        $this->latte = MenuItem::create([
            'category_id' => $category->id,
            'name' => 'Latte',
            'price' => 23000,
        ]);
        $hot = $this->latte->variants()->create(['name' => 'Hot', 'price' => 23000]);
        $ice = $this->latte->variants()->create(['name' => 'Ice', 'price' => 23000]);
        $this->hotId = $hot->id;
        $this->iceId = $ice->id;

        $this->americano = MenuItem::create([
            'category_id' => $category->id,
            'name' => 'Americano',
            'price' => 21000,
        ]);

        $this->susu = Ingredient::create([
            'name' => 'Susu',
            'base_unit' => 'ml',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'avg_cost_k' => 18000,
            'modifier_tag' => 'susu',
        ]);
        $this->oat = Ingredient::create([
            'name' => 'Oat Milk',
            'base_unit' => 'ml',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'avg_cost_k' => 30000,
            'modifier_tag' => 'susu',
        ]);
        $this->gula = Ingredient::create([
            'name' => 'Gula',
            'base_unit' => 'g',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'avg_cost_k' => 15000,
            'modifier_tag' => 'gula',
        ]);

        $base = Recipe::create(['menu_item_id' => $this->latte->id]);
        $base->items()->create(['ingredient_id' => $this->susu->id, 'qty' => 100]);
        $base->items()->create(['ingredient_id' => $this->gula->id, 'qty' => 10]);

        $iceRecipe = Recipe::create(['menu_item_id' => $this->latte->id, 'variant_id' => $this->iceId]);
        $iceRecipe->items()->create(['ingredient_id' => $this->susu->id, 'qty' => 150]);

        $susuGroup = ModifierGroup::create([
            'name' => 'Susu',
            'selection' => 'single',
            'sort_order' => 1,
        ]);
        $susuGroup->options()->create([
            'name' => 'Regular',
            'short_label' => 'REGULAR',
            'price_delta' => 0,
            'is_default' => true,
            'sort_order' => 1,
        ]);
        $oat = $susuGroup->options()->create([
            'name' => 'Oat Milk',
            'short_label' => 'OAT MILK',
            'price_delta' => 5000,
            'sort_order' => 2,
        ]);
        $oat->effects()->create([
            'mode' => 'replace',
            'target_ingredient_id' => $this->susu->id,
            'value' => $this->oat->id,
        ]);
        $this->oatOptionId = $oat->id;

        MenuItemModifierGroup::create([
            'menu_item_id' => $this->latte->id,
            'group_id' => $susuGroup->id,
            'variant_ids' => [$this->iceId],
            'sort_order' => 1,
        ]);

        $sugarGroup = ModifierGroup::create([
            'name' => 'Gula',
            'selection' => 'single',
            'is_required' => true,
            'sort_order' => 2,
        ]);
        $normal = $sugarGroup->options()->create([
            'name' => 'Normal',
            'short_label' => 'NORMAL',
            'price_delta' => 0,
            'is_default' => true,
            'sort_order' => 1,
        ]);
        $normal->effects()->create(['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 100]);
        $less = $sugarGroup->options()->create([
            'name' => 'Less Sugar',
            'short_label' => 'LESS SUGAR',
            'price_delta' => 0,
            'sort_order' => 2,
        ]);
        $less->effects()->create(['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 50]);
        $this->normalSugarId = $normal->id;

        MenuItemModifierGroup::create([
            'menu_item_id' => $this->latte->id,
            'group_id' => $sugarGroup->id,
            'sort_order' => 2,
        ]);

        $toppingGroup = ModifierGroup::create([
            'name' => 'Topping',
            'selection' => 'multi',
            'max_select' => 1,
            'sort_order' => 3,
        ]);
        $this->bobaId = $toppingGroup->options()->create([
            'name' => 'Boba',
            'short_label' => 'BOBA',
            'price_delta' => 3000,
            'sort_order' => 1,
        ])->id;
        $this->jellyId = $toppingGroup->options()->create([
            'name' => 'Jelly',
            'short_label' => 'JELLY',
            'price_delta' => 3000,
            'sort_order' => 2,
        ])->id;

        MenuItemModifierGroup::create([
            'menu_item_id' => $this->latte->id,
            'group_id' => $toppingGroup->id,
            'sort_order' => 3,
        ]);

        $levelGroup = ModifierGroup::create([
            'name' => 'Level',
            'selection' => 'single',
            'is_required' => true,
            'sort_order' => 1,
        ]);
        $levelGroup->options()->create([
            'name' => 'Normal',
            'short_label' => 'NORMAL',
            'price_delta' => 0,
            'sort_order' => 1,
        ]);

        MenuItemModifierGroup::create([
            'menu_item_id' => $this->americano->id,
            'group_id' => $levelGroup->id,
            'sort_order' => 1,
        ]);
    }

    public function test_resep_varian_overlay_dan_pilihan_bawaan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->latte->id,
                'variant_id' => $this->iceId,
                'qty' => 1,
            ]],
        ])->assertOk()->assertJsonPath('total', 23000);

        $item = OrderItem::firstOrFail();
        $this->assertSame(['Ice'], [$item->variant->name]);
        $this->assertSame([
            ['ingredient_id' => $this->susu->id, 'qty_per_unit' => 150],
            ['ingredient_id' => $this->gula->id, 'qty_per_unit' => 10],
        ], $item->consumption);
        $this->assertDatabaseHas('ingredient_movements', ['ingredient_id' => $this->susu->id, 'qty_delta' => -150]);
    }

    public function test_opsi_terbatas_varian_ditolak_untuk_varian_lain(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-2',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->latte->id,
                'variant_id' => $this->hotId,
                'qty' => 1,
                'option_ids' => [$this->oatOptionId],
            ]],
        ])->assertStatus(422);

        $this->assertSame(0, Order::count());
    }

    public function test_efek_replace_memindahkan_konsumsi_bahan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-3',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->latte->id,
                'variant_id' => $this->iceId,
                'qty' => 1,
                'option_ids' => [$this->oatOptionId],
            ]],
        ])->assertOk()->assertJsonPath('total', 28000);

        $item = OrderItem::firstOrFail();
        $this->assertSame([
            ['ingredient_id' => $this->oat->id, 'qty_per_unit' => 150],
            ['ingredient_id' => $this->gula->id, 'qty_per_unit' => 10],
        ], $item->consumption);

        $this->assertSame(1000, $this->susu->fresh()->stock_qty);
        $this->assertSame(850, $this->oat->fresh()->stock_qty);
    }

    public function test_grup_wajib_tanpa_bawaan_ditolak_sampai_dipilih(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-4',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->americano->id,
                'qty' => 1,
            ]],
        ])->assertStatus(422);

        $optionId = $this->americano->modifierGroupLinks()->first()->group->options()->first()->id;

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-5',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->americano->id,
                'qty' => 1,
                'option_ids' => [$optionId],
            ]],
        ])->assertOk();
    }

    public function test_max_select_ditaati(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'modifier-6',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->latte->id,
                'variant_id' => $this->iceId,
                'qty' => 1,
                'option_ids' => [$this->bobaId, $this->jellyId],
            ]],
        ])->assertStatus(422);
    }
}
