<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\MenuDiscount;
use App\Models\MenuItem;
use App\Models\MenuItemModifierGroup;
use App\Models\ModifierGroup;
use App\Models\Recipe;
use Illuminate\Database\Seeder;

/**
 * Data dummy khusus testing. Dipisah dari MenuSeeder (menu asli) dan ditandai
 * is_dummy = true agar mudah dikenali serta tidak terhapus saat MenuSeeder jalan.
 */
class DummyDataSeeder extends Seeder
{
    public function run(): void
    {
        $categoryMeta = [
            'Minuman' => ['station' => 'bar', 'sort_order' => 1],
            'Bakery' => ['station' => 'bar', 'sort_order' => 2],
            'Additional' => ['station' => 'bar', 'sort_order' => 3],
            'Dessert' => ['station' => 'bar', 'sort_order' => 4],
            'Makanan Berat' => ['station' => 'kitchen', 'sort_order' => 5],
            'Cemilan' => ['station' => 'kitchen', 'sort_order' => 6],
        ];

        $categories = [];
        foreach ($categoryMeta as $name => $meta) {
            $categories[$name] = Category::withTrashed()->firstOrCreate(
                ['name' => $name],
                ['station' => $meta['station'], 'sort_order' => $meta['sort_order'], 'is_active' => true]
            );

            if ($categories[$name]->trashed()) {
                $categories[$name]->restore();
            }
        }

        $items = [
            'Minuman' => [['Kopi Susu Dummy', 20000], ['Matcha Latte Dummy', 25000], ['Es Coklat Dummy', 18000]],
            'Bakery' => [['Croissant Dummy', 18000], ['Roti Coklat Dummy', 15000]],
            'Additional' => [['Extra Shot', 5000], ['Susu Almond', 7000], ['Susu Oat', 8000], ['Flavored Cream', 5000], ['Extra Es', 2000]],
            'Dessert' => [['Brownies Dummy', 22000]],
            'Makanan Berat' => [['Nasi Goreng Dummy', 25000], ['Mie Goreng Dummy', 24000]],
            'Cemilan' => [['Kentang Goreng Dummy', 15000]],
        ];

        $created = [];

        foreach ($items as $categoryName => $rows) {
            $category = $categories[$categoryName];

            foreach ($rows as $index => [$name, $price]) {
                $item = MenuItem::withTrashed()->updateOrCreate(
                    ['category_id' => $category->id, 'name' => $name],
                    [
                        'price' => $price,
                        'is_available' => true,
                        'is_dummy' => true,
                        'sort_order' => 100 + $index,
                    ]
                );

                if ($item->trashed()) {
                    $item->restore();
                }

                $created[$name] = $item;
            }
        }

        $ingredients = [
            ['name' => 'Beras Dummy', 'station' => 'kitchen', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 5000, 'avg_cost_k' => 12000, 'min_stock' => 1000],
            ['name' => 'Telur Dummy', 'station' => 'kitchen', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 2000, 'avg_cost_k' => 25000, 'min_stock' => 500],
            ['name' => 'Tepung Dummy', 'station' => 'kitchen', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 3000, 'avg_cost_k' => 12000, 'min_stock' => 500],
            ['name' => 'Sirup Dummy', 'station' => 'bar', 'base_unit' => 'ml', 'pack_label' => '1 liter', 'pack_size' => 1000, 'stock_qty' => 2000, 'avg_cost_k' => 30000, 'min_stock' => 500],
            ['name' => 'Kopi Dummy', 'station' => 'bar', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 1500, 'avg_cost_k' => 100000, 'min_stock' => 300],
            ['name' => 'Gula Aren Dummy', 'station' => 'bar', 'base_unit' => 'g', 'pack_label' => '1 kg', 'pack_size' => 1000, 'stock_qty' => 2000, 'avg_cost_k' => 20000, 'min_stock' => 500],
            ['name' => 'Susu UHT', 'station' => 'shared', 'base_unit' => 'ml', 'pack_label' => '1 liter', 'pack_size' => 1000, 'stock_qty' => 4000, 'avg_cost_k' => 18000, 'min_stock' => 1000],
            ['name' => 'Es Batu', 'station' => 'shared', 'base_unit' => 'g', 'pack_label' => 'pack', 'pack_size' => 5000, 'stock_qty' => 10000, 'avg_cost_k' => 1000, 'min_stock' => 5000],
        ];

        $ingredientModels = [];
        foreach ($ingredients as $row) {
            $ingredientModels[$row['name']] = Ingredient::query()->updateOrCreate(
                ['name' => $row['name']],
                array_merge($row, ['is_dummy' => true, 'is_active' => true])
            );
        }

        $recipes = [
            'Nasi Goreng Dummy' => [
                'items' => ['Beras Dummy' => 200, 'Telur Dummy' => 90, 'Tepung Dummy' => 15],
                'costs' => ['Gas & bumbu' => 1200],
            ],
            'Mie Goreng Dummy' => [
                'items' => ['Tepung Dummy' => 150, 'Telur Dummy' => 80],
                'costs' => ['Gas & bumbu' => 1000],
            ],
            'Kopi Susu Dummy' => [
                'items' => ['Kopi Dummy' => 18, 'Susu UHT' => 100, 'Gula Aren Dummy' => 12],
                'costs' => ['Cup & tutup' => 1500],
            ],
            'Matcha Latte Dummy' => [
                'items' => ['Susu UHT' => 150, 'Gula Aren Dummy' => 15],
                'costs' => ['Cup & tutup' => 1500],
            ],
            'Es Coklat Dummy' => [
                'items' => ['Susu UHT' => 120, 'Gula Aren Dummy' => 20],
                'costs' => ['Cup & tutup' => 1500],
            ],
        ];

        foreach ($recipes as $menuName => $recipeData) {
            $menu = $created[$menuName] ?? null;
            if (! $menu) {
                continue;
            }

            $recipe = Recipe::updateOrCreate(
                ['menu_item_id' => $menu->id, 'variant_id' => null],
                []
            );

            $recipe->items()->delete();
            $recipe->costs()->delete();

            foreach ($recipeData['items'] as $ingredientName => $qty) {
                $ingredient = $ingredientModels[$ingredientName] ?? null;
                if ($ingredient) {
                    $recipe->items()->create(['ingredient_id' => $ingredient->id, 'qty' => $qty]);
                }
            }

            foreach ($recipeData['costs'] as $label => $amount) {
                $recipe->costs()->create(['label' => $label, 'amount' => $amount]);
            }

            $menu->update(['hpp_source' => 'recipe']);
        }

        $gula = ModifierGroup::updateOrCreate(
            ['name' => 'Gula'],
            ['selection' => 'single', 'is_required' => true, 'max_select' => null, 'sort_order' => 1, 'is_active' => true]
        );
        foreach ([['Normal', 'NORMAL', true], ['Less Sugar', 'LESS SUGAR', false], ['No Sugar', 'NO SUGAR', false]] as $i => [$name, $short, $default]) {
            $gula->options()->updateOrCreate(
                ['name' => $name],
                ['short_label' => $short, 'price_delta' => 0, 'is_default' => $default, 'sort_order' => $i + 1, 'is_active' => true]
            );
        }

        $es = ModifierGroup::updateOrCreate(
            ['name' => 'Es'],
            ['selection' => 'single', 'is_required' => false, 'max_select' => null, 'sort_order' => 2, 'is_active' => true]
        );
        foreach ([['Normal', 'NORMAL ICE', true], ['Less Ice', 'LESS ICE', false], ['No Ice', 'NO ICE', false]] as $i => [$name, $short, $default]) {
            $es->options()->updateOrCreate(
                ['name' => $name],
                ['short_label' => $short, 'price_delta' => 0, 'is_default' => $default, 'sort_order' => $i + 1, 'is_active' => true]
            );
        }

        $extra = ModifierGroup::updateOrCreate(
            ['name' => 'Extra'],
            ['selection' => 'multi', 'is_required' => false, 'max_select' => 2, 'sort_order' => 3, 'is_active' => true]
        );
        foreach ([['Extra Shot', 'EXTRA SHOT', 5000], ['Susu Almond', 'SUSU ALMOND', 7000], ['Susu Oat', 'SUSU OAT', 8000], ['Flavored Cream', 'FLAVORED CREAM', 5000]] as $i => [$name, $short, $price]) {
            $extra->options()->updateOrCreate(
                ['name' => $name],
                ['short_label' => $short, 'price_delta' => $price, 'is_default' => false, 'sort_order' => $i + 1, 'is_active' => true]
            );
        }

        foreach (['Kopi Susu Dummy', 'Matcha Latte Dummy', 'Es Coklat Dummy'] as $menuName) {
            $menu = $created[$menuName] ?? null;
            if (! $menu) {
                continue;
            }

            foreach ([[$gula, 1], [$es, 2], [$extra, 3]] as [$group, $sort]) {
                MenuItemModifierGroup::updateOrCreate(
                    ['menu_item_id' => $menu->id, 'group_id' => $group->id],
                    ['variant_ids' => null, 'sort_order' => $sort]
                );
            }
        }

        if (isset($created['Croissant Dummy'])) {
            MenuDiscount::updateOrCreate(
                ['menu_item_id' => $created['Croissant Dummy']->id],
                ['type' => 'percent', 'value' => 20, 'is_active' => true]
            );
        }

        if (isset($created['Kopi Susu Dummy'])) {
            MenuDiscount::updateOrCreate(
                ['menu_item_id' => $created['Kopi Susu Dummy']->id],
                ['type' => 'nominal', 'value' => 3000, 'is_active' => true]
            );
        }
    }
}
