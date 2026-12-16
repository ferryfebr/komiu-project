<?php

namespace Database\Seeders;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\MenuItemModifierGroup;
use App\Models\ModifierGroup;
use App\Models\Recipe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DemoSetupSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $ingredients = $this->seedIngredients();
            $groups = $this->seedGroups($ingredients);
            $this->seedRecipes($ingredients);
            $this->attachGroups($groups);
        });
    }

    /**
     * @return Collection<string, Ingredient>
     */
    private function seedIngredients(): Collection
    {
        $rows = [
            ['name' => 'Kopi', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 5000, 'avg_cost_k' => 100000, 'min_stock' => 500, 'modifier_tag' => 'kopi'],
            ['name' => 'Susu', 'base_unit' => 'ml', 'pack_label' => '1 liter', 'pack_size' => 1000, 'stock_qty' => 20000, 'avg_cost_k' => 18000, 'min_stock' => 2000, 'modifier_tag' => 'susu'],
            ['name' => 'Gula Aren', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 5000, 'avg_cost_k' => 20000, 'min_stock' => 500, 'modifier_tag' => 'gula'],
            ['name' => 'Oat Milk', 'base_unit' => 'ml', 'pack_label' => '1 liter', 'pack_size' => 1000, 'stock_qty' => 10000, 'avg_cost_k' => 30000, 'min_stock' => 1000, 'modifier_tag' => 'susu'],
            ['name' => 'Es Batu', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 20000, 'avg_cost_k' => 1000, 'min_stock' => 1000, 'modifier_tag' => 'es'],
        ];

        $result = collect();

        foreach ($rows as $row) {
            $result->put($row['name'], Ingredient::firstOrCreate(['name' => $row['name']], $row));
        }

        return $result;
    }

    /**
     * @param  Collection<string, Ingredient>  $ingredients
     * @return array<string, ModifierGroup>
     */
    private function seedGroups(Collection $ingredients): array
    {
        $groups = [];

        $gula = ModifierGroup::updateOrCreate(
            ['name' => 'Gula'],
            ['selection' => 'single', 'is_required' => true, 'max_select' => null, 'sort_order' => 1, 'is_active' => true]
        );
        $this->option($gula, 'Normal', 'NORMAL', 0, true, 1, [
            ['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 100],
        ]);
        $this->option($gula, 'Less Sugar', 'LESS SUGAR', 0, false, 2, [
            ['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 50],
        ]);
        $this->option($gula, 'No Sugar', 'NO SUGAR', 0, false, 3, [
            ['mode' => 'multiply', 'target_tag' => 'gula', 'value' => 0],
        ]);
        $groups['gula'] = $gula;

        $es = ModifierGroup::updateOrCreate(
            ['name' => 'Es'],
            ['selection' => 'single', 'is_required' => false, 'max_select' => null, 'sort_order' => 2, 'is_active' => true]
        );
        $this->option($es, 'Normal', 'NORMAL ICE', 0, true, 1, []);
        $this->option($es, 'Less Ice', 'LESS ICE', 0, false, 2, []);
        $this->option($es, 'No Ice', 'NO ICE', 0, false, 3, []);
        $groups['es'] = $es;

        $extra = ModifierGroup::updateOrCreate(
            ['name' => 'Extra'],
            ['selection' => 'multi', 'is_required' => false, 'max_select' => 2, 'sort_order' => 3, 'is_active' => true]
        );
        $this->option($extra, 'Extra Shot', 'EXTRA SHOT', 5000, false, 1, [
            ['mode' => 'add', 'target_ingredient_id' => $ingredients->get('Kopi')->id, 'value' => 18],
        ]);
        $this->option($extra, 'Oat Milk', 'OAT MILK', 5000, false, 2, [
            ['mode' => 'replace', 'target_ingredient_id' => $ingredients->get('Susu')->id, 'value' => $ingredients->get('Oat Milk')->id],
        ]);
        $this->option($extra, 'Flavored Cream', 'FLAVORED CREAM', 5000, false, 3, []);
        $groups['extra'] = $extra;

        $saus = ModifierGroup::updateOrCreate(
            ['name' => 'Saus'],
            ['selection' => 'single', 'is_required' => true, 'max_select' => null, 'sort_order' => 4, 'is_active' => true]
        );
        $this->option($saus, 'Nashville', 'NASHVILLE', 0, false, 1, []);
        $this->option($saus, 'Blackpaper', 'BLACKPAPER', 0, false, 2, []);
        $groups['saus'] = $saus;

        return $groups;
    }

    /**
     * @param  array<int, array<string, mixed>>  $effects
     */
    private function option(ModifierGroup $group, string $name, string $shortLabel, int $priceDelta, bool $isDefault, int $sort, array $effects): void
    {
        $option = $group->options()->updateOrCreate(
            ['name' => $name],
            [
                'short_label' => $shortLabel,
                'price_delta' => $priceDelta,
                'is_default' => $isDefault,
                'sort_order' => $sort,
                'is_active' => true,
            ]
        );

        $option->effects()->delete();

        foreach ($effects as $effect) {
            $option->effects()->create($effect);
        }
    }

    /**
     * @param  Collection<string, Ingredient>  $ingredients
     */
    private function seedRecipes(Collection $ingredients): void
    {
        $this->setRecipe('Kopi Kalcer', $ingredients, ['Kopi' => 18, 'Susu' => 100, 'Gula Aren' => 10], ['Cup & tutup' => 1500]);
        $this->setRecipe('Kopi Gen Z', $ingredients, ['Kopi' => 18, 'Susu' => 120, 'Gula Aren' => 15], ['Cup & tutup' => 1500]);
        $this->setRecipe('Latte', $ingredients, ['Kopi' => 18, 'Susu' => 150], ['Cup & tutup' => 1500]);
        $this->setRecipe('Capuccino', $ingredients, ['Kopi' => 18, 'Susu' => 120], ['Cup & tutup' => 1500]);
        $this->setRecipe('Amer', $ingredients, ['Kopi' => 18], ['Cup & tutup' => 1000]);
        $this->setRecipe('Choba', $ingredients, ['Kopi' => 18, 'Susu' => 100, 'Gula Aren' => 10], ['Cup & tutup' => 1500]);
        $this->setRecipe('Maba', $ingredients, ['Kopi' => 18, 'Susu' => 100, 'Gula Aren' => 10], ['Cup & tutup' => 1500]);

        foreach (['Latte' => 180, 'Capuccino' => 150, 'Choba' => 120, 'Maba' => 120] as $menuName => $susuQty) {
            $menu = MenuItem::where('name', $menuName)->first();
            $variant = $menu?->variants()->where('name', 'Ice')->first();

            if ($menu && $variant) {
                $this->setRecipe($menuName, $ingredients, ['Susu' => $susuQty], [], $variant->id);
            }
        }
    }

    /**
     * @param  Collection<string, Ingredient>  $ingredients
     */
    private function setRecipe(string $menuName, Collection $ingredients, array $items, array $costs = [], ?int $variantId = null): void
    {
        $menu = MenuItem::where('name', $menuName)->first();

        if (! $menu) {
            return;
        }

        $recipe = Recipe::updateOrCreate(
            ['menu_item_id' => $menu->id, 'variant_id' => $variantId],
            []
        );

        $recipe->items()->delete();
        $recipe->costs()->delete();

        foreach ($items as $ingredientName => $qty) {
            $ingredient = $ingredients->get($ingredientName);

            if ($ingredient) {
                $recipe->items()->create(['ingredient_id' => $ingredient->id, 'qty' => $qty]);
            }
        }

        foreach ($costs as $label => $amount) {
            $recipe->costs()->create(['label' => $label, 'amount' => $amount]);
        }

        if ($variantId === null) {
            $menu->update(['hpp_source' => 'recipe']);
        }
    }

    /**
     * @param  array<string, ModifierGroup>  $groups
     */
    private function attachGroups(array $groups): void
    {
        $drinkCategories = ['Coffee Signature', 'Black & White Based', 'Non Coffee & Tea Series', 'Mocktail'];
        $drinks = MenuItem::query()
            ->whereHas('category', fn ($query) => $query->whereIn('name', $drinkCategories))
            ->with('variants')
            ->get();

        foreach ($drinks as $item) {
            $iceVariantId = $item->variants->firstWhere('name', 'Ice')?->id;

            $this->attach($item, $groups['gula'], null, 1);
            $this->attach($item, $groups['es'], $iceVariantId ? [$iceVariantId] : null, 2);
            $this->attach($item, $groups['extra'], null, 3);
        }

        $karage = MenuItem::where('name', 'Chicken Karage')->first();

        if ($karage) {
            $this->attach($karage, $groups['saus'], null, 1);
        }
    }

    private function attach(MenuItem $item, ModifierGroup $group, ?array $variantIds, int $sortOrder): void
    {
        MenuItemModifierGroup::updateOrCreate(
            ['menu_item_id' => $item->id, 'group_id' => $group->id],
            ['variant_ids' => $variantIds, 'sort_order' => $sortOrder]
        );
    }
}
