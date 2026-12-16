<?php

namespace Tests\Feature;

use App\Jobs\RecalculateMenuHpp;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\Recipe;
use App\Models\RecipeCost;
use App\Models\Shift;
use App\Models\User;
use App\Services\HppCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HppAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private MenuItem $menu;

    private MenuItemVariant $variant;

    private Ingredient $susu;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1']);

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'role' => 'owner',
        ]);
        $this->kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'role' => 'kasir',
        ]);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $this->menu = MenuItem::create([
            'category_id' => Category::create(['name' => 'Coffee'])->id,
            'name' => 'Latte',
            'price' => 30000,
            'hpp' => 5000,
        ]);
        $this->variant = $this->menu->variants()->create(['name' => 'Large', 'price' => 35000]);

        $this->susu = Ingredient::create([
            'name' => 'Susu',
            'base_unit' => 'ml',
            'pack_size' => 1000,
            'stock_qty' => 10000,
            'avg_cost_k' => 19200,
            'modifier_tag' => 'susu',
        ]);

        $baseRecipe = Recipe::create(['menu_item_id' => $this->menu->id]);
        $baseRecipe->items()->create(['ingredient_id' => $this->susu->id, 'qty' => 100]);
        RecipeCost::create(['recipe_id' => $baseRecipe->id, 'label' => 'Gas', 'amount' => 500]);

        $variantRecipe = Recipe::create(['menu_item_id' => $this->menu->id, 'variant_id' => $this->variant->id]);
        $variantRecipe->items()->create(['ingredient_id' => $this->susu->id, 'qty' => 150]);
    }

    public function test_hpp_memakai_contoh_moving_average_19200(): void
    {
        $calculator = app(HppCalculator::class);

        $this->assertSame(1920 + 500, $calculator->forMenuItem($this->menu));
        $this->assertSame(2880 + 500, $calculator->forMenuItem($this->menu, $this->variant->id));
    }

    public function test_pembulatan_dilakukan_sekali_di_akhir(): void
    {
        $menu = MenuItem::create([
            'category_id' => Category::create(['name' => 'Test'])->id,
            'name' => 'Bulat',
            'price' => 1000,
        ]);
        $a = Ingredient::create(['name' => 'A', 'base_unit' => 'g', 'pack_size' => 1, 'stock_qty' => 0, 'avg_cost_k' => 500]);
        $b = Ingredient::create(['name' => 'B', 'base_unit' => 'g', 'pack_size' => 1, 'stock_qty' => 0, 'avg_cost_k' => 500]);

        $recipe = Recipe::create(['menu_item_id' => $menu->id]);
        $recipe->items()->create(['ingredient_id' => $a->id, 'qty' => 1]);
        $recipe->items()->create(['ingredient_id' => $b->id, 'qty' => 1]);

        $this->assertSame(1, app(HppCalculator::class)->forMenuItem($menu));
    }

    public function test_job_memperbarui_cache_menu_dan_varian(): void
    {
        (new RecalculateMenuHpp)->handle(app(HppCalculator::class));

        $this->menu->refresh();
        $this->variant->refresh();

        $this->assertSame(2420, $this->menu->hpp);
        $this->assertSame('recipe', $this->menu->hpp_source);
        $this->assertSame(3380, $this->variant->hpp);
    }

    public function test_snapshot_unit_hpp_tidak_berubah_setelah_harga_bahan_naik(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'hpp-auto-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->menu->id, 'qty' => 1]],
        ])->assertOk();

        $item = OrderItem::firstOrFail();
        $this->assertSame(2420, $item->unit_hpp);

        $this->susu->update(['avg_cost_k' => 38400]);
        (new RecalculateMenuHpp)->handle(app(HppCalculator::class));

        $this->assertSame(4340, $this->menu->fresh()->hpp);
        $this->assertSame(2420, $item->fresh()->unit_hpp);
    }

    public function test_menu_tanpa_resep_tetap_memakai_hpp_manual(): void
    {
        $manual = MenuItem::create([
            'category_id' => Category::create(['name' => 'Manual'])->id,
            'name' => 'Air Mineral',
            'price' => 7000,
            'hpp' => 3000,
            'hpp_source' => 'manual',
        ]);

        (new RecalculateMenuHpp)->handle(app(HppCalculator::class));

        $this->assertSame('manual', $manual->fresh()->hpp_source);
        $this->assertSame(3000, $manual->fresh()->hpp);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'hpp-auto-2',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $manual->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('order_items', ['menu_item_id' => $manual->id, 'unit_hpp' => 3000]);
    }

    public function test_perubahan_resep_dan_harga_bahan_memicu_job(): void
    {
        Queue::fake();

        $this->actingAs($this->owner)->put(route('menu.recipe.update', $this->menu), [
            'items' => [['ingredient_id' => $this->susu->id, 'qty' => 120]],
        ])->assertRedirect();

        Queue::assertPushed(RecalculateMenuHpp::class);

        Queue::fake();
        $this->susu->update(['avg_cost_k' => 20000]);

        Queue::assertPushed(RecalculateMenuHpp::class);
    }

    public function test_spv_melihat_hpp_dan_laba_di_dashboard(): void
    {
        $spv = User::create([
            'name' => 'SPV',
            'username' => 'spv-hpp',
            'password' => 'password123',
            'role' => 'spv',
        ]);

        $this->actingAs($spv)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Omset Bersih');

        $this->actingAs($spv)->get(route('hpp.index'))->assertOk();
    }
}
