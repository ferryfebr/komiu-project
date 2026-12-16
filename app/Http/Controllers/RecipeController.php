<?php

namespace App\Http\Controllers;

use App\Jobs\RecalculateMenuHpp;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\ModifierGroup;
use App\Models\Recipe;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecipeController extends Controller
{
    public function edit(MenuItem $item): View
    {
        $item->load(['variants', 'recipes.items', 'recipes.costs', 'modifierGroupLinks']);

        $baseRecipe = $item->recipes->firstWhere('variant_id', null);
        $variantRecipes = $item->recipes->whereNotNull('variant_id')->keyBy('variant_id');
        $ingredients = Ingredient::query()->orderBy('name')->get();
        $groups = ModifierGroup::query()
            ->with('options')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $links = $item->modifierGroupLinks->keyBy('group_id');

        return view('menu.recipe', compact('item', 'baseRecipe', 'variantRecipes', 'ingredients', 'groups', 'links'));
    }

    public function update(Request $request, MenuItem $item): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
            'items.*.qty' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'costs' => ['nullable', 'array'],
            'costs.*.label' => ['nullable', 'string', 'max:60'],
            'costs.*.amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants' => ['nullable', 'array'],
            'variants.*.items' => ['nullable', 'array'],
            'variants.*.items.*.ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
            'variants.*.items.*.qty' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants.*.costs' => ['nullable', 'array'],
            'variants.*.costs.*.label' => ['nullable', 'string', 'max:60'],
            'variants.*.costs.*.amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['integer', 'exists:modifier_groups,id'],
            'group_variants' => ['nullable', 'array'],
            'group_variants.*' => ['nullable', 'array'],
            'group_variants.*.*' => ['integer', 'exists:menu_item_variants,id'],
        ]);

        $item->load('variants');

        if ($item->track_stock) {
            throw ValidationException::withMessages([
                'items' => 'Menu ini memakai stok menu. Kosongkan resep atau matikan stok menu terlebih dahulu.',
            ]);
        }

        $old = [
            'recipes' => $item->recipes()->with(['items', 'costs'])->get()->toArray(),
            'groups' => $item->modifierGroupLinks()->get()->toArray(),
        ];

        DB::transaction(function () use ($request, $item, $data) {
            $baseHasContent = $this->syncRecipe(
                $item,
                null,
                $data['items'] ?? [],
                $data['costs'] ?? [],
                false
            );

            $variantIds = $item->variants->pluck('id')->map(fn ($id) => (int) $id)->all();
            $variantHasContent = false;

            foreach ($variantIds as $variantId) {
                $rows = $data['variants'][$variantId] ?? [];

                $hasContent = $this->syncRecipe(
                    $item,
                    $variantId,
                    $rows['items'] ?? [],
                    $rows['costs'] ?? [],
                    true
                );

                $variantHasContent = $variantHasContent || $hasContent;
            }

            $item->update(['hpp_source' => $baseHasContent || $variantHasContent ? 'recipe' : 'manual']);

            $submittedGroups = collect($request->input('groups', []))
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->values();

            $item->modifierGroupLinks()
                ->whereNotIn('group_id', $submittedGroups->all())
                ->delete();

            foreach ($submittedGroups as $index => $groupId) {
                $variantSelection = collect($request->input('group_variants.'.$groupId, []))
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $item->modifierGroupLinks()->updateOrCreate(
                    ['group_id' => $groupId],
                    ['variant_ids' => $variantSelection === [] ? null : $variantSelection, 'sort_order' => $index]
                );
            }
        });

        ActivityLogger::log('recipe_updated', 'Resep '.$item->name.' diperbarui', $item, [
            'old' => $old,
            'new' => [
                'recipes' => $item->recipes()->with(['items', 'costs'])->get()->toArray(),
                'groups' => $item->modifierGroupLinks()->get()->toArray(),
            ],
        ]);

        RecalculateMenuHpp::dispatch();

        return back()->with('success', 'Resep dan pilihan tambahan disimpan.');
    }

    private function syncRecipe(MenuItem $item, ?int $variantId, array $items, array $costs, bool $keepZero): bool
    {
        $recipe = Recipe::firstOrCreate([
            'menu_item_id' => $item->id,
            'variant_id' => $variantId,
        ]);

        $hasInput = collect($items)->contains(fn ($row) => (int) ($row['ingredient_id'] ?? 0) > 0)
            || collect($costs)->contains(fn ($row) => trim((string) ($row['label'] ?? '')) !== '');

        if (! $hasInput) {
            $recipe->delete();

            return false;
        }

        $recipe->items()->delete();
        $recipe->costs()->delete();

        $hasContent = false;

        foreach ($items as $row) {
            $ingredientId = (int) ($row['ingredient_id'] ?? 0);
            $qty = (int) ($row['qty'] ?? 0);

            if ($ingredientId <= 0) {
                continue;
            }

            if ($qty === 0 && ! $keepZero) {
                continue;
            }

            $recipe->items()->create([
                'ingredient_id' => $ingredientId,
                'qty' => $qty,
            ]);

            if ($qty > 0) {
                $hasContent = true;
            }
        }

        foreach ($costs as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $amount = (int) ($row['amount'] ?? 0);

            if ($label === '') {
                continue;
            }

            $recipe->costs()->create([
                'label' => $label,
                'amount' => $amount,
            ]);

            if ($amount > 0) {
                $hasContent = true;
            }
        }

        if (! $hasContent && ! $keepZero) {
            $recipe->delete();

            return false;
        }

        return $hasContent;
    }
}
