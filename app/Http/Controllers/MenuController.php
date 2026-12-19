<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Services\ActivityLogger;
use App\Services\MenuImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MenuController extends Controller
{
    public function __construct(private readonly MenuImageService $images) {}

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
            'station' => ['nullable', 'in:bar,kitchen'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $category = Category::create([
            'name' => $data['name'],
            'station' => $data['station'] ?? 'kitchen',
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
            'station' => ['nullable', 'in:bar,kitchen'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $old = ['name' => $category->name, 'station' => $category->station, 'sort_order' => $category->sort_order];
        $category->update([
            'name' => $data['name'],
            'station' => $data['station'] ?? $category->station,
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
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:40'],
            'variants.*.price' => ['required_with:variants', 'integer', 'min:0', 'max:100000000'],
            'variants.*.hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $imagePath = $request->hasFile('image') ? $this->images->store($request->file('image')) : null;

        $item = MenuItem::create([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'image_path' => $imagePath,
            'price' => $data['price'],
            'hpp' => $data['hpp'] ?? null,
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
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_image' => ['nullable', 'boolean'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:40'],
            'variants.*.price' => ['required_with:variants', 'integer', 'min:0', 'max:100000000'],
            'variants.*.hpp' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $hasRecipe = $item->recipes()->exists();

        $old = ['name' => $item->name, 'price' => $item->price, 'hpp' => $item->hpp, 'hpp_source' => $item->hpp_source, 'category_id' => $item->category_id];
        $attributes = [
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
        ];

        $oldImage = $item->image_path;
        if ($request->hasFile('image')) {
            $attributes['image_path'] = $this->images->store($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $attributes['image_path'] = null;
        }

        if ($hasRecipe) {
            $attributes['hpp_source'] = 'recipe';
        } else {
            $attributes['hpp'] = $data['hpp'] ?? null;
            $attributes['hpp_source'] = 'manual';
        }

        $item->update($attributes);

        if ($oldImage && array_key_exists('image_path', $attributes) && $oldImage !== $item->image_path) {
            $this->images->delete($oldImage);
        }

        if ($request->boolean('variants_managed')) {
            $submitted = collect($data['variants'] ?? [])
                ->filter(fn ($variant) => trim((string) ($variant['name'] ?? '')) !== '');

            $keepIds = $submitted->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

            $item->variants()->whereNotIn('id', $keepIds)->delete();

            foreach ($submitted as $variant) {
                $attributes = [
                    'name' => $variant['name'],
                    'price' => (int) $variant['price'],
                    'is_available' => true,
                ];

                if (! $hasRecipe) {
                    $attributes['hpp'] = $variant['hpp'] ?? null;
                }

                if (! empty($variant['id'])) {
                    $item->variants()->where('id', (int) $variant['id'])->update($attributes);
                } else {
                    $item->variants()->create($attributes);
                }
            }
        }

        $newLog = collect($data)->except(['image', 'remove_image'])->all();
        $old['image_path'] = $oldImage;
        $newLog['image_path'] = $item->image_path;

        ActivityLogger::log('menu_updated', 'Menu '.$item->name.' diperbarui', $item, ['old' => $old, 'new' => $newLog]);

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

    public function toggle(MenuItem $item): RedirectResponse
    {
        $item->update(['is_available' => ! $item->is_available]);

        return back()->with('success', "Status {$item->name} diperbarui.");
    }

    public function destroy(MenuItem $item): RedirectResponse
    {
        $name = $item->name;
        $this->images->delete($item->image_path);
        $item->delete();

        ActivityLogger::log('menu_deleted', 'Menu '.$name.' dihapus', $item);

        return back()->with('success', "Menu {$name} dihapus.");
    }

    public function image(MenuItem $item): StreamedResponse
    {
        abort_unless($item->image_path && Storage::disk('public')->exists($item->image_path), 404);

        return Storage::disk('public')->response($item->image_path);
    }
}
