<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Recipe;
use App\Models\RecipeCost;
use Illuminate\Support\Collection;

class HppCalculator
{
    public function __construct(private readonly RecipeConsumptionService $consumption) {}

    public function forMenuItem(MenuItem $menu, ?int $variantId = null): ?int
    {
        $quantities = $this->consumption->effectiveRecipe($menu, $variantId);
        $manualTotal = $this->manualCost($menu, $variantId);

        if ($quantities === [] && $manualTotal === 0) {
            return null;
        }

        return $this->ingredientCost($quantities) + $manualTotal;
    }

    /**
     * @param  array<int, array{ingredient_id:int, qty_per_unit:int}>  $consumption
     */
    public function fromConsumption(array $consumption, int $manualCost = 0): int
    {
        if ($consumption === []) {
            return $manualCost;
        }

        $ingredients = Ingredient::query()
            ->whereIn('id', collect($consumption)->pluck('ingredient_id')->map(fn ($id) => (int) $id)->all())
            ->get()
            ->keyBy('id');

        $sum = 0;

        foreach ($consumption as $row) {
            $ingredient = $ingredients->get((int) $row['ingredient_id']);
            $sum += (int) $row['qty_per_unit'] * (int) ($ingredient?->avg_cost_k ?? 0);
        }

        return (int) round($sum / 1000) + $manualCost;
    }

    public function manualCost(MenuItem $menu, ?int $variantId = null): int
    {
        return (int) $this->costRows($menu, $variantId)->sum('amount');
    }

    /**
     * @return array{ingredients: array<int, array{name:string, qty:int, unit:string, avg_cost_k:int}>, manual: array<int, array{label:string, amount:int}>, ingredient_total:int, manual_total:int, hpp:int, has_recipe:bool}
     */
    public function breakdown(MenuItem $menu, ?int $variantId = null): array
    {
        $quantities = $this->consumption->effectiveRecipe($menu, $variantId);
        $ingredients = Ingredient::query()
            ->whereIn('id', array_keys($quantities))
            ->get()
            ->keyBy('id');

        $rows = [];
        $sum = 0;

        foreach ($quantities as $ingredientId => $qty) {
            $ingredient = $ingredients->get((int) $ingredientId);

            if (! $ingredient) {
                continue;
            }

            $avgCostK = (int) $ingredient->avg_cost_k;
            $sum += (int) $qty * $avgCostK;
            $rows[] = [
                'name' => $ingredient->name,
                'qty' => (int) $qty,
                'unit' => $ingredient->base_unit,
                'avg_cost_k' => $avgCostK,
            ];
        }

        $manual = $this->costRows($menu, $variantId)
            ->map(fn (RecipeCost $cost) => ['label' => $cost->label, 'amount' => (int) $cost->amount])
            ->values()
            ->all();

        $ingredientTotal = (int) round($sum / 1000);
        $manualTotal = (int) collect($manual)->sum('amount');

        return [
            'ingredients' => $rows,
            'manual' => $manual,
            'ingredient_total' => $ingredientTotal,
            'manual_total' => $manualTotal,
            'hpp' => $ingredientTotal + $manualTotal,
            'has_recipe' => $rows !== [] || $manual !== [],
        ];
    }

    /**
     * @param  array<int, int>  $quantities
     */
    private function ingredientCost(array $quantities): int
    {
        $ingredients = Ingredient::query()
            ->whereIn('id', array_keys($quantities))
            ->get()
            ->keyBy('id');

        $sum = 0;

        foreach ($quantities as $ingredientId => $qty) {
            $ingredient = $ingredients->get((int) $ingredientId);
            $sum += (int) $qty * (int) ($ingredient?->avg_cost_k ?? 0);
        }

        return (int) round($sum / 1000);
    }

    private function costRows(MenuItem $menu, ?int $variantId): Collection
    {
        $recipeIds = Recipe::query()
            ->where('menu_item_id', $menu->id)
            ->where(function ($query) use ($variantId) {
                $query->whereNull('variant_id');

                if ($variantId !== null) {
                    $query->orWhere('variant_id', $variantId);
                }
            })
            ->pluck('id');

        if ($recipeIds->isEmpty()) {
            return collect();
        }

        return RecipeCost::query()
            ->whereIn('recipe_id', $recipeIds)
            ->orderBy('id')
            ->get();
    }
}
