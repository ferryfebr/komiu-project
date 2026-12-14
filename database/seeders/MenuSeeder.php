<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        Setting::put('outlet_name', 'NARA RESTO');
        Setting::put('outlet_address', 'Jl. Tadulako Unit 12, Toili Jaya, Kab. Banggai');
        Setting::put('receipt_footer', 'Terima kasih atas kunjungan Anda');

        $sambal = fn (int $price) => [
            ['name' => 'Sambal Terasi', 'price' => $price],
            ['name' => 'Sambal Dadak', 'price' => $price],
            ['name' => 'Sambal Matah', 'price' => $price],
        ];

        $groups = [
            [
                'name' => 'Makanan',
                'sort_order' => 1,
                'items' => [
                    ['name' => 'Nasi Goreng Original', 'price' => 25000],
                    ['name' => 'Nasi Goreng Seafood', 'price' => 30000],
                    ['name' => 'Nasi Goreng Nara', 'price' => 35000],
                    ['name' => 'Soto Ayam Dumble', 'price' => 30000],
                    ['name' => 'Ayam Goreng Nara', 'price' => 45000, 'variants' => $sambal(45000)],
                    ['name' => 'Ayam Goreng Kota', 'price' => 35000, 'variants' => $sambal(35000)],
                ],
            ],
            [
                'name' => 'Snack',
                'sort_order' => 2,
                'items' => [
                    ['name' => 'Pisang Goreng', 'price' => 15000],
                    ['name' => 'Kentang Goreng', 'price' => 15000],
                    ['name' => 'Tempe Mendoan', 'price' => 15000],
                    ['name' => 'Nuget (isi 4)', 'price' => 20000],
                    ['name' => 'Wafel', 'price' => 45000],
                    ['name' => 'Dimsum (isi 3)', 'price' => 20000],
                ],
            ],
            [
                'name' => 'Sambal',
                'sort_order' => 3,
                'items' => $sambal(5000),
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

            foreach ($group['items'] as $row) {
                $item = MenuItem::withTrashed()->updateOrCreate(
                    ['category_id' => $category->id, 'name' => $row['name']],
                    ['price' => $row['price'], 'is_available' => true]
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