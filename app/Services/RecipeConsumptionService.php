<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\MenuItem;
use App\Models\ModifierOption;
use App\Models\ModifierOptionEffect;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Collection;

class RecipeConsumptionService
{
    /**
     * @param  Collection<int, ModifierOption>  $selectedOptions
     * @return array<int, array{ingredient_id:int, qty_per_unit:int}>
     */
    public function resolve(MenuItem $menu, ?int $variantId, Collection $selectedOptions): array
    {
        $quantities = $this->effectiveRecipe($menu, $variantId);

        $selectedOptions = $selectedOptions->sortBy([
            fn (ModifierOption $option) => $option->group?->sort_order ?? 0,
            fn (ModifierOption $option) => $option->sort_order,
            fn (ModifierOption $option) => $option->id,
        ])->values();

        $ingredientIds = array_keys($quantities);
        $extraIds = $selectedOptions
            ->flatMap(fn (ModifierOption $option) => $option->effects)
            ->flatMap(function ($effect) {
                return [$effect->target_ingredient_id, $effect->mode === 'replace' ? $effect->value : null];
            })
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $ingredients = Ingredient::query()
            ->whereIn('id', array_values(array_unique(array_merge($ingredientIds, $extraIds))))
            ->get()
            ->keyBy('id');

        foreach ($selectedOptions as $option) {
            foreach ($option->effects as $effect) {
                $this->applyEffect($quantities, $effect, $ingredients);
            }
        }

        $result = [];

        foreach ($quantities as $ingredientId => $qty) {
            $qty = (int) $qty;

            if ($qty > 0) {
                $result[] = ['ingredient_id' => (int) $ingredientId, 'qty_per_unit' => $qty];
            }
        }

        usort($result, fn (array $a, array $b) => $a['ingredient_id'] <=> $b['ingredient_id']);

        return $result;
    }

    /**
     * @return array<int, int>
     */
    public function effectiveRecipe(MenuItem $menu, ?int $variantId): array
    {
        $recipes = Recipe::query()
            ->with('items')
            ->where('menu_item_id', $menu->id)
            ->where(function ($query) use ($variantId) {
                $query->whereNull('variant_id');

                if ($variantId !== null) {
                    $query->orWhere('variant_id', $variantId);
                }
            })
            ->get();

        $base = $recipes->firstWhere('variant_id', null);
        $variant = $variantId !== null ? $recipes->firstWhere('variant_id', $variantId) : null;

        $quantities = [];

        foreach ($base?->items ?? [] as $item) {
            $quantities[(int) $item->ingredient_id] = (int) $item->qty;
        }

        foreach ($variant?->items ?? [] as $item) {
            $ingredientId = (int) $item->ingredient_id;
            $qty = (int) $item->qty;

            if ($qty <= 0) {
                unset($quantities[$ingredientId]);
            } else {
                $quantities[$ingredientId] = $qty;
            }
        }

        return $quantities;
    }

    public function consume(Order $order, OrderItem $item, User $user, ?int $qty = null): void
    {
        $qty ??= (int) $item->qty;

        if ($qty <= 0) {
            return;
        }

        $consumption = collect($item->consumption ?? [])->sortBy('ingredient_id')->values();

        if ($consumption->isEmpty()) {
            return;
        }

        $ids = $consumption->pluck('ingredient_id')->map(fn ($id) => (int) $id)->all();
        $ingredients = Ingredient::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($consumption as $row) {
            $ingredient = $ingredients->get((int) $row['ingredient_id']);
            $total = (int) $row['qty_per_unit'] * $qty;

            if (! $ingredient || $total <= 0) {
                continue;
            }

            $ingredient->decrement('stock_qty', $total);
            $ingredient->refresh();

            IngredientMovement::create([
                'ingredient_id' => $ingredient->id,
                'type' => 'sale',
                'qty_delta' => -$total,
                'stock_after' => $ingredient->stock_qty,
                'unit_cost_k' => $ingredient->avg_cost_k,
                'reason' => 'Penjualan',
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'user_id' => $user->id,
            ]);
        }
    }

    public function return(OrderItem $item, int $qty, User $user, string $reason, string $type = 'void_return'): void
    {
        if ($qty <= 0) {
            return;
        }

        $consumption = collect($item->consumption ?? [])->sortBy('ingredient_id')->values();

        if ($consumption->isEmpty()) {
            return;
        }

        $ids = $consumption->pluck('ingredient_id')->map(fn ($id) => (int) $id)->all();
        $ingredients = Ingredient::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($consumption as $row) {
            $ingredient = $ingredients->get((int) $row['ingredient_id']);
            $total = (int) $row['qty_per_unit'] * $qty;

            if (! $ingredient || $total <= 0) {
                continue;
            }

            $ingredient->increment('stock_qty', $total);
            $ingredient->refresh();

            IngredientMovement::create([
                'ingredient_id' => $ingredient->id,
                'type' => $type,
                'qty_delta' => $total,
                'stock_after' => $ingredient->stock_qty,
                'unit_cost_k' => $ingredient->avg_cost_k,
                'reason' => $reason,
                'order_id' => $item->order_id,
                'order_item_id' => $item->id,
                'user_id' => $user->id,
            ]);
        }
    }

    public function waste(Ingredient $ingredient, int $qty, User $user, string $reason): Ingredient
    {
        $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);
        $locked->decrement('stock_qty', max(0, $qty));
        $locked->refresh();

        IngredientMovement::create([
            'ingredient_id' => $locked->id,
            'type' => 'waste',
            'qty_delta' => -max(0, $qty),
            'stock_after' => $locked->stock_qty,
            'unit_cost_k' => $locked->avg_cost_k,
            'reason' => $reason,
            'user_id' => $user->id,
        ]);

        return $locked;
    }

    public function opname(Ingredient $ingredient, int $countedQty, User $user, ?string $reason = null): Ingredient
    {
        $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);
        $diff = $countedQty - (int) $locked->stock_qty;
        $locked->update(['stock_qty' => $countedQty]);

        IngredientMovement::create([
            'ingredient_id' => $locked->id,
            'type' => 'opname',
            'qty_delta' => $diff,
            'stock_after' => $locked->stock_qty,
            'unit_cost_k' => $locked->avg_cost_k,
            'reason' => $reason ?? 'Stok opname',
            'user_id' => $user->id,
        ]);

        return $locked;
    }

    /**
     * @param  array<int, int>  $quantities
     * @param  ModifierOptionEffect  $effect
     */
    private function applyEffect(array &$quantities, $effect, Collection $ingredients): void
    {
        if ($effect->mode === 'multiply') {
            $targets = $this->targetIds($quantities, $effect, $ingredients);

            foreach ($targets as $ingredientId) {
                $qty = (int) ($quantities[$ingredientId] ?? 0);
                $quantities[$ingredientId] = max(0, (int) round($qty * (int) $effect->value / 100));
            }

            return;
        }

        if ($effect->mode === 'add') {
            $ingredientId = (int) $effect->target_ingredient_id;

            if ($ingredientId > 0) {
                $quantities[$ingredientId] = max(0, (int) ($quantities[$ingredientId] ?? 0) + (int) $effect->value);
            }

            return;
        }

        if ($effect->mode === 'replace') {
            $replacementId = (int) $effect->value;
            $sources = $this->targetIds($quantities, $effect, $ingredients);

            if ($replacementId <= 0 || $sources === []) {
                return;
            }

            foreach ($sources as $sourceId) {
                $qty = (int) ($quantities[$sourceId] ?? 0);

                if ($qty <= 0 || $sourceId === $replacementId) {
                    continue;
                }

                $quantities[$replacementId] = (int) ($quantities[$replacementId] ?? 0) + $qty;
                unset($quantities[$sourceId]);
            }
        }
    }

    /**
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function targetIds(array $quantities, $effect, Collection $ingredients): array
    {
        if ($effect->target_ingredient_id !== null) {
            return isset($quantities[(int) $effect->target_ingredient_id])
                ? [(int) $effect->target_ingredient_id]
                : [];
        }

        if ($effect->target_tag === null) {
            return [];
        }

        $ids = [];

        foreach (array_keys($quantities) as $ingredientId) {
            $ingredient = $ingredients->get((int) $ingredientId);

            if ($ingredient && $ingredient->modifier_tag === $effect->target_tag) {
                $ids[] = (int) $ingredientId;
            }
        }

        return $ids;
    }
}
