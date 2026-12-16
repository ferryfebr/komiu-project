<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $hotIce = fn (int $price) => [
            ['name' => 'Hot', 'price' => $price],
            ['name' => 'Ice', 'price' => $price],
        ];

        $groups = [
            [
                'name' => 'Coffee Signature',
                'sort_order' => 1,
                'items' => [
                    ['name' => 'Kopi Kalcer', 'price' => 27000],
                    ['name' => 'Kopi Ghosting', 'price' => 27000],
                    ['name' => 'Kopi Move On', 'price' => 27000],
                    ['name' => 'Kopi Milenial', 'price' => 29000],
                    ['name' => 'Kopi Gen Z', 'price' => 29000],
                    ['name' => 'Kopi Alpha', 'price' => 29000],
                    ['name' => 'Kopi Komiu', 'price' => 28000],
                    ['name' => 'Kopi Teman', 'price' => 23000],
                    ['name' => 'Kopi Ha Te Es', 'price' => 23000],
                    ['name' => 'Kopi Pacar', 'price' => 25000],
                    ['name' => 'Kopi Mantan', 'price' => 25000],
                ],
            ],
            [
                'name' => 'Black & White Based',
                'sort_order' => 2,
                'items' => [
                    ['name' => 'Amer', 'price' => 21000, 'variants' => $hotIce(21000)],
                    ['name' => 'Latte', 'price' => 23000, 'variants' => $hotIce(23000)],
                    ['name' => 'Capuccino', 'price' => 23000, 'variants' => $hotIce(23000)],
                    ['name' => 'Magic', 'price' => 25000],
                ],
            ],
            [
                'name' => 'Non Coffee & Tea Series',
                'sort_order' => 3,
                'items' => [
                    ['name' => 'Choba', 'price' => 22000, 'variants' => $hotIce(22000)],
                    ['name' => 'Chore', 'price' => 26000],
                    ['name' => 'Chomel', 'price' => 29000],
                    ['name' => 'Maba', 'price' => 27000, 'variants' => $hotIce(27000)],
                    ['name' => 'Matchacih', 'price' => 29000],
                    ['name' => 'Matcha Komiu', 'price' => 30000],
                    ['name' => 'Feel Mary', 'price' => 30000],
                    ['name' => 'Thai Tea', 'price' => 23000],
                    ['name' => 'Lemonade Tea', 'price' => 22000],
                    ['name' => 'Peachy Tea', 'price' => 25000],
                    ['name' => 'Komiu Tea', 'price' => 25000],
                ],
            ],
            [
                'name' => 'Mocktail',
                'sort_order' => 4,
                'items' => [
                    ['name' => "Susu'po", 'price' => 27000],
                    ['name' => 'Kembang Desa', 'price' => 27000],
                    ['name' => 'Doty', 'price' => 27000],
                    ['name' => 'Primadona', 'price' => 29000],
                ],
            ],
            [
                'name' => 'Nasi Goreng Series',
                'sort_order' => 5,
                'items' => [
                    ['name' => 'Nasi Goreng Merah', 'price' => 33000],
                    ['name' => 'Nasi Goreng JKT', 'price' => 33000],
                    ['name' => 'Nasi Goreng Ikan Asin', 'price' => 33000],
                    ['name' => 'Nasi Goreng Rica Rica', 'price' => 33000],
                    ['name' => 'Nasi Goreng Seafood', 'price' => 35000],
                    ['name' => 'Nasi Goreng Chicken Katsu', 'price' => 35000],
                    ['name' => 'Nasi Goreng Kampung', 'price' => 35000],
                    ['name' => 'Nasi Goreng Daging', 'price' => 38000],
                ],
            ],
            [
                'name' => 'Mie Series',
                'sort_order' => 6,
                'items' => [
                    ['name' => 'Mie Goreng JKT', 'price' => 33000],
                    ['name' => 'Mie Goreng Hokian', 'price' => 33000],
                    ['name' => 'Mie Goreng Seafood', 'price' => 35000],
                    ['name' => 'Mie Kuah', 'price' => 35000],
                    ['name' => 'Mie Titi', 'price' => 35000],
                    ['name' => 'Spaghetti Carbonara', 'price' => 33000],
                    ['name' => 'Spaghetti Aglio Elio', 'price' => 33000],
                    ['name' => 'Mie Ayam Jamur', 'price' => 33000],
                    ['name' => 'Mie Godok', 'price' => 33000],
                    ['name' => 'Kwetiau Goreng JKT', 'price' => 33000],
                    ['name' => 'Kwetiau Goreng Hokian', 'price' => 33000],
                    ['name' => 'Kwetiau Kuah', 'price' => 33000],
                    ['name' => 'Kwetiau Goreng Seafood', 'price' => 35000],
                ],
            ],
            [
                'name' => 'Rice Bowl',
                'sort_order' => 7,
                'items' => [
                    ['name' => 'Chicken Sambal Mata', 'price' => 30000],
                    ['name' => 'Chicken Salted Eeg', 'price' => 30000],
                    ['name' => 'Prawn Salted Eeg', 'price' => 30000],
                    ['name' => 'Ayam Bakar Taliwang', 'price' => 35000],
                    ['name' => 'Ayam Goreng Kremes', 'price' => 35000],
                    ['name' => 'Sayap Ayam Cabe Garam', 'price' => 30000],
                    ['name' => 'Chicken Katsu', 'price' => 28000],
                    ['name' => 'Chicken Karage', 'price' => 28000],
                ],
            ],
            [
                'name' => 'Menu Sharing',
                'sort_order' => 8,
                'items' => [
                    ['name' => 'Ayam Goreng Kecap', 'price' => 40000],
                    ['name' => 'Ayam Goreng Mentega', 'price' => 40000],
                    ['name' => 'Ayam Goreng Rica Rica', 'price' => 40000],
                    ['name' => 'Ayam Goreng Asam Manis', 'price' => 40000],
                    ['name' => 'Cumi Goreng Kecap', 'price' => 42000],
                    ['name' => 'Cumi Goreng Tepung', 'price' => 42000],
                    ['name' => 'Cumi Goreng Asam Manis', 'price' => 42000],
                    ['name' => 'Cumi Goreng Rica Rica', 'price' => 42000],
                    ['name' => 'Udang Goreng Mentega', 'price' => 45000],
                    ['name' => 'Udang Goreng Tepung', 'price' => 45000],
                    ['name' => 'Udang Goreng Asam Manis', 'price' => 46000],
                    ['name' => 'Udang Blackpaper', 'price' => 45000],
                ],
            ],
            [
                'name' => 'Junks Food',
                'sort_order' => 9,
                'items' => [
                    ['name' => 'Burger Komiu', 'price' => 27000],
                    ['name' => 'Sandwich Komiu', 'price' => 25000],
                    ['name' => 'Mix Platter', 'price' => 43000],
                    ['name' => 'Double Fritters', 'price' => 23000],
                    ['name' => 'Sistagor', 'price' => 23000],
                    ['name' => 'French Fries', 'price' => 20000],
                ],
            ],
            [
                'name' => 'Snacks',
                'sort_order' => 11,
                'items' => [
                    ['name' => 'Pisang Lowe', 'price' => 15000],
                    ['name' => 'Pisang Goreng', 'price' => 20000],
                    ['name' => 'Pisang Fla', 'price' => 30000],
                    ['name' => 'Cheese Cake Lotus', 'price' => 48000],
                    ['name' => 'Cheese Cake Lemon', 'price' => 40000],
                    ['name' => 'Caramel Cheese', 'price' => 25000],
                ],
            ],
        ];

        $desiredNames = collect($groups)
            ->flatMap(fn ($group) => collect($group['items'])->pluck('name'))
            ->all();

        $keepCategoryNames = collect($groups)->pluck('name')->all();

        MenuItem::query()
            ->whereNotIn('name', $desiredNames)
            ->get()
            ->each(fn (MenuItem $item) => $item->delete());

        Category::query()
            ->whereNotIn('name', $keepCategoryNames)
            ->get()
            ->each(function (Category $category) {
                $category->update(['is_active' => false]);
                $category->delete();
            });

        foreach ($groups as $group) {
            $category = Category::withTrashed()->firstOrCreate(
                ['name' => $group['name']],
                ['sort_order' => $group['sort_order'], 'is_active' => true]
            );

            if ($category->trashed()) {
                $category->restore();
            }

            $category->update([
                'sort_order' => $group['sort_order'],
                'is_active' => true,
            ]);

            foreach ($group['items'] as $index => $row) {
                $item = MenuItem::withTrashed()->updateOrCreate(
                    ['category_id' => $category->id, 'name' => $row['name']],
                    ['price' => $row['price'], 'is_available' => true, 'sort_order' => $index + 1]
                );

                if ($item->trashed()) {
                    $item->restore();
                }

                $variants = $row['variants'] ?? [];
                $variantNames = collect($variants)->pluck('name')->all();

                $item->variants()->whereNotIn('name', $variantNames)->delete();

                foreach ($variants as $variant) {
                    $item->variants()->updateOrCreate(
                        ['name' => $variant['name']],
                        ['price' => $variant['price'], 'is_available' => true]
                    );
                }
            }
        }
    }
}
