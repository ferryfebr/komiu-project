<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\MenuItem;
use App\Models\ModifierGroup;
use App\Models\ModifierOptionEffect;
use App\Models\Recipe;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'role' => 'owner',
        ]);
    }

    public function test_owner_membuat_dan_mengubah_bahan_tanpa_mengubah_stok_langsung(): void
    {
        $this->actingAs($this->owner)->post(route('ingredients.store'), [
            'name' => 'Susu',
            'base_unit' => 'ml',
            'pack_label' => '1 liter',
            'pack_size' => 1000,
            'min_stock' => 500,
            'modifier_tag' => 'susu',
            'is_active' => '1',
        ])->assertRedirect();

        $ingredient = Ingredient::where('name', 'Susu')->firstOrFail();

        $this->assertSame(0, $ingredient->stock_qty);

        $this->actingAs($this->owner)->put(route('ingredients.update', $ingredient), [
            'name' => 'Susu Segar',
            'base_unit' => 'ml',
            'pack_label' => '1 liter',
            'pack_size' => 1000,
            'min_stock' => 600,
            'modifier_tag' => 'susu',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame('Susu Segar', $ingredient->fresh()->name);
        $this->assertSame(0, $ingredient->fresh()->stock_qty);
    }

    public function test_resep_varian_biaya_manual_dan_pemasangan_modifier_disimpan(): void
    {
        $menu = MenuItem::create(['category_id' => Category::create(['name' => 'Coffee'])->id, 'name' => 'Latte', 'price' => 23000]);
        $variant = $menu->variants()->create(['name' => 'Large', 'price' => 26000]);

        $susu = Ingredient::create(['name' => 'Susu', 'base_unit' => 'ml', 'pack_size' => 1000, 'stock_qty' => 1000, 'avg_cost_k' => 18000, 'modifier_tag' => 'susu']);
        $kopi = Ingredient::create(['name' => 'Kopi', 'base_unit' => 'g', 'pack_size' => 1000, 'stock_qty' => 1000, 'avg_cost_k' => 100000, 'modifier_tag' => 'kopi']);

        $group = ModifierGroup::create(['name' => 'Susu', 'selection' => 'single', 'sort_order' => 1]);

        $this->actingAs($this->owner)->put(route('menu.recipe.update', $menu), [
            'items' => [
                ['ingredient_id' => $susu->id, 'qty' => 100],
                ['ingredient_id' => $kopi->id, 'qty' => 18],
            ],
            'costs' => [['label' => 'Gas', 'amount' => 500]],
            'variants' => [
                $variant->id => [
                    'items' => [['ingredient_id' => $susu->id, 'qty' => 150]],
                    'costs' => [['label' => 'Cup besar', 'amount' => 1000]],
                ],
            ],
            'groups' => [$group->id],
            'group_variants' => [$group->id => [$variant->id]],
        ])->assertRedirect();

        $base = Recipe::where('menu_item_id', $menu->id)->whereNull('variant_id')->firstOrFail();
        $variantRecipe = Recipe::where('menu_item_id', $menu->id)->where('variant_id', $variant->id)->firstOrFail();

        $this->assertSame(2, $base->items()->count());
        $this->assertSame(500, $base->costs()->firstOrFail()->amount);
        $this->assertSame(150, $variantRecipe->items()->firstOrFail()->qty);
        $this->assertSame(1000, $variantRecipe->costs()->firstOrFail()->amount);

        $this->assertSame('recipe', $menu->fresh()->hpp_source);
        $this->assertSame([$variant->id], $menu->modifierGroupLinks()->firstOrFail()->variant_ids);
    }

    public function test_resep_ditolak_bila_menu_memakai_stok_menu(): void
    {
        $menu = MenuItem::create([
            'category_id' => Category::create(['name' => 'Minuman'])->id,
            'name' => 'Air Mineral',
            'price' => 7000,
            'track_stock' => true,
            'stock_qty' => 10,
        ]);
        $susu = Ingredient::create(['name' => 'Susu', 'base_unit' => 'ml', 'pack_size' => 1000, 'stock_qty' => 1000]);

        $this->actingAs($this->owner)->put(route('menu.recipe.update', $menu), [
            'items' => [['ingredient_id' => $susu->id, 'qty' => 100]],
        ])->assertSessionHasErrors('items');

        $this->assertSame(0, Recipe::count());
    }

    public function test_waste_dan_opname_membuat_movement(): void
    {
        $gula = Ingredient::create([
            'name' => 'Gula',
            'base_unit' => 'g',
            'pack_size' => 1000,
            'stock_qty' => 1000,
            'min_stock' => 200,
            'avg_cost_k' => 15000,
        ]);

        $this->actingAs($this->owner)->post(route('stock.waste'), [
            'ingredient_id' => $gula->id,
            'qty' => 50,
            'reason' => 'Tumpah',
        ])->assertRedirect();

        $this->assertSame(950, $gula->fresh()->stock_qty);
        $this->assertDatabaseHas('ingredient_movements', [
            'ingredient_id' => $gula->id,
            'type' => 'waste',
            'qty_delta' => -50,
            'stock_after' => 950,
        ]);

        $this->actingAs($this->owner)->post(route('stock.opname'), [
            'counts' => [$gula->id => 900],
            'note' => 'Hitung fisik',
        ])->assertRedirect();

        $this->assertSame(900, $gula->fresh()->stock_qty);
        $this->assertSame(1, StockOpname::count());
        $this->assertDatabaseHas('stock_opname_lines', [
            'ingredient_id' => $gula->id,
            'system_qty' => 950,
            'counted_qty' => 900,
            'diff' => -50,
        ]);
        $this->assertDatabaseHas('ingredient_movements', [
            'ingredient_id' => $gula->id,
            'type' => 'opname',
            'qty_delta' => -50,
        ]);
        $this->assertSame(2, IngredientMovement::count());
    }

    public function test_crud_grup_opsi_dan_efek_modifier(): void
    {
        $this->actingAs($this->owner)->post(route('modifiers.group.store'), [
            'name' => 'Gula',
            'selection' => 'single',
            'is_required' => '1',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect();

        $group = ModifierGroup::where('name', 'Gula')->firstOrFail();

        $this->actingAs($this->owner)->post(route('modifiers.option.store', $group), [
            'name' => 'Less Sugar',
            'short_label' => 'LESS SUGAR',
            'price_delta' => 0,
            'is_default' => '1',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertRedirect();

        $option = $group->options()->firstOrFail();

        $this->actingAs($this->owner)->post(route('modifiers.effect.store', $option), [
            'mode' => 'multiply',
            'target_tag' => 'gula',
            'value' => 50,
        ])->assertRedirect();

        $effect = ModifierOptionEffect::firstOrFail();

        $this->assertSame('multiply', $effect->mode);
        $this->assertSame('gula', $effect->target_tag);
        $this->assertSame(50, $effect->value);
    }
}
