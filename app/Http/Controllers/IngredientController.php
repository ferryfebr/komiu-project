<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IngredientController extends Controller
{
    public function index(): View
    {
        $ingredients = Ingredient::query()
            ->withCount('recipeItems')
            ->orderBy('name')
            ->get();

        return view('ingredients.index', compact('ingredients'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:ingredients,name'],
            'station' => ['nullable', Rule::in(Ingredient::STATIONS)],
            'base_unit' => ['required', Rule::in(['g', 'ml'])],
            'pack_label' => ['nullable', 'string', 'max:40'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:100000000'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'modifier_tag' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $ingredient = Ingredient::create([
            'name' => $data['name'],
            'station' => $data['station'] ?? 'kitchen',
            'base_unit' => $data['base_unit'],
            'pack_label' => $data['pack_label'] ?? null,
            'pack_size' => $data['pack_size'],
            'min_stock' => $data['min_stock'] ?? 0,
            'modifier_tag' => $data['modifier_tag'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'stock_qty' => 0,
            'avg_cost_k' => 0,
        ]);

        ActivityLogger::log('ingredient_created', 'Bahan '.$ingredient->name.' ditambahkan', $ingredient);

        return back()->with('success', 'Bahan ditambahkan.');
    }

    public function update(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('ingredients', 'name')->ignore($ingredient->id)],
            'station' => ['nullable', Rule::in(Ingredient::STATIONS)],
            'base_unit' => ['required', Rule::in(['g', 'ml'])],
            'pack_label' => ['nullable', 'string', 'max:40'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:100000000'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'modifier_tag' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $old = $ingredient->only(['name', 'station', 'base_unit', 'pack_label', 'pack_size', 'min_stock', 'modifier_tag', 'is_active']);

        $ingredient->update([
            'name' => $data['name'],
            'station' => $data['station'] ?? $ingredient->station,
            'base_unit' => $data['base_unit'],
            'pack_label' => $data['pack_label'] ?? null,
            'pack_size' => $data['pack_size'],
            'min_stock' => $data['min_stock'] ?? 0,
            'modifier_tag' => $data['modifier_tag'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        ActivityLogger::log('ingredient_updated', 'Bahan '.$ingredient->name.' diperbarui', $ingredient, [
            'old' => $old,
            'new' => $ingredient->only(['name', 'station', 'base_unit', 'pack_label', 'pack_size', 'min_stock', 'modifier_tag', 'is_active']),
        ]);

        return back()->with('success', 'Bahan diperbarui.');
    }

    public function toggle(Ingredient $ingredient): RedirectResponse
    {
        $ingredient->update(['is_active' => ! $ingredient->is_active]);

        ActivityLogger::log('ingredient_toggled', 'Status bahan '.$ingredient->name.' diubah', $ingredient);

        return back()->with('success', 'Status bahan diperbarui.');
    }

    public function destroy(Ingredient $ingredient): RedirectResponse
    {
        if ($ingredient->recipeItems()->exists()) {
            return back()->withErrors([
                'ingredient' => 'Bahan ini dipakai resep. Nonaktifkan saja, jangan dihapus.',
            ]);
        }

        $name = $ingredient->name;
        $ingredient->delete();

        ActivityLogger::log('ingredient_deleted', 'Bahan '.$name.' dihapus', $ingredient);

        return back()->with('success', 'Bahan dihapus.');
    }
}
