<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(): View
    {
        $categories = Category::with(['menuItems' => fn ($q) => $q->orderBy('name'), 'menuItems.variants'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $soldOut = MenuItem::where('is_available', false)->count();

        return view('menu.index', compact('categories', 'soldOut'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $category = Category::create([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        ActivityLogger::log('category_created', 'Kategori '.$category->name.' ditambahkan', $category);

        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $old = ['name' => $category->name, 'sort_order' => $category->sort_order];
        $category->update([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? $category->sort_order,
        ]);

        ActivityLogger::log('category_updated', 'Kategori '.$category->name.' diperbarui', $category, ['old' => $old, 'new' => $data]);

        return back()->with('success', 'Kategori diperbarui.');
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        if ($category->menuItems()->exists()) {
            return back()->withErrors(['category' => "Kategori {$category->name} masih punya menu. Pindahkan atau hapus menunya dulu."]);
        }

        $name = $category->name;
        $category->update(['is_active' => false]);
        $category->delete();

        ActivityLogger::log('category_deleted', 'Kategori '.$name.' dihapus', $category);

        return back()->with('success', "Kategori {$name} dihapus.");
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $this->withoutEmptyVariants($request);

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_tanpa_nasi' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'hpp_tanpa_nasi' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:40'],
            'variants.*.price' => ['required_with:variants', 'integer', 'min:0', 'max:100000000'],
            'variants.*.hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $isFood = $this->isFoodCategory((int) $data['category_id']);

        $item = MenuItem::create([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'hpp' => $data['hpp'] ?? null,
            'price_tanpa_nasi' => $isFood ? ($data['price_tanpa_nasi'] ?? null) : null,
            'hpp_tanpa_nasi' => $isFood ? ($data['hpp_tanpa_nasi'] ?? null) : null,
            'is_available' => true,
        ]);

        foreach ($data['variants'] ?? [] as $variant) {
            if (trim((string) $variant['name']) === '') {
                continue;
            }
            $item->variants()->create([
                'name' => $variant['name'],
                'price' => $variant['price'],
                'hpp' => $variant['hpp'] ?? null,
                'is_available' => true,
            ]);
        }

        ActivityLogger::log('menu_created', 'Menu '.$item->name.' ditambahkan', $item, ['price' => $item->price]);

        return back()->with('success', 'Menu ditambahkan.');
    }

    public function update(Request $request, MenuItem $item): RedirectResponse
    {
        $this->withoutEmptyVariants($request);

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_tanpa_nasi' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'hpp_tanpa_nasi' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:40'],
            'variants.*.price' => ['required_with:variants', 'integer', 'min:0', 'max:100000000'],
            'variants.*.hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $isFood = $this->isFoodCategory((int) $data['category_id']);

        $old = ['name' => $item->name, 'price' => $item->price, 'hpp' => $item->hpp, 'category_id' => $item->category_id];
        $item->update([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'hpp' => $data['hpp'] ?? null,
            'price_tanpa_nasi' => $isFood ? ($data['price_tanpa_nasi'] ?? null) : null,
            'hpp_tanpa_nasi' => $isFood ? ($data['hpp_tanpa_nasi'] ?? null) : null,
        ]);

        if ($request->boolean('variants_managed')) {
            $submitted = collect($data['variants'] ?? [])
                ->filter(fn ($variant) => trim((string) ($variant['name'] ?? '')) !== '');

            $keepIds = $submitted->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

            $item->variants()->whereNotIn('id', $keepIds)->delete();

            foreach ($submitted as $variant) {
                $attributes = [
                    'name' => $variant['name'],
                    'price' => (int) $variant['price'],
                    'hpp' => $variant['hpp'] ?? null,
                    'is_available' => true,
                ];

                if (! empty($variant['id'])) {
                    $item->variants()->where('id', (int) $variant['id'])->update($attributes);
                } else {
                    $item->variants()->create($attributes);
                }
            }
        }

        ActivityLogger::log('menu_updated', 'Menu '.$item->name.' diperbarui', $item, ['old' => $old, 'new' => $data]);

        return back()->with('success', 'Menu diperbarui.');
    }

    private function withoutEmptyVariants(Request $request): void
    {
        $variants = $request->input('variants');

        if (! is_array($variants)) {
            return;
        }

        $request->merge([
            'variants' => collect($variants)
                ->filter(fn ($variant) => is_array($variant) && trim((string) ($variant['name'] ?? '')) !== '')
                ->values()
                ->all(),
        ]);
    }

    private function isFoodCategory(int $categoryId): bool
    {
        $category = Category::find($categoryId);

        return $category !== null && str_contains(strtolower($category->name), 'makanan');
    }

    public function toggle(MenuItem $item): RedirectResponse
    {
        $item->update(['is_available' => ! $item->is_available]);

        return back()->with('success', "Status {$item->name} diperbarui.");
    }

    public function destroy(MenuItem $item): RedirectResponse
    {
        $name = $item->name;
        $item->delete();

        ActivityLogger::log('menu_deleted', 'Menu '.$name.' dihapus', $item);

        return back()->with('success', "Menu {$name} dihapus.");
    }
}
