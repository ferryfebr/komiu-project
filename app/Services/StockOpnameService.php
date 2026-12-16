<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StockOpnameService
{
    public function __construct(private readonly RecipeConsumptionService $consumption) {}

    /**
     * @param  array<int|string, int|string>  $counts
     */
    public function finalize(User $user, array $counts, ?string $note = null): StockOpname
    {
        return DB::transaction(function () use ($user, $counts, $note) {
            $opname = StockOpname::create([
                'user_id' => $user->id,
                'status' => 'final',
                'note' => $note,
                'finalized_at' => now(),
            ]);

            $ingredients = Ingredient::query()
                ->whereIn('id', array_map('intval', array_keys($counts)))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($counts as $ingredientId => $countedQty) {
                $ingredient = $ingredients->get((int) $ingredientId);

                if (! $ingredient) {
                    continue;
                }

                $systemQty = (int) $ingredient->stock_qty;
                $counted = (int) $countedQty;

                StockOpnameLine::create([
                    'opname_id' => $opname->id,
                    'ingredient_id' => $ingredient->id,
                    'system_qty' => $systemQty,
                    'counted_qty' => $counted,
                    'diff' => $counted - $systemQty,
                ]);

                if ($counted !== $systemQty) {
                    $this->consumption->opname($ingredient, $counted, $user, $note);
                }
            }

            return $opname;
        });
    }
}
