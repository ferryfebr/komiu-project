<?php

namespace App\Observers;

use App\Jobs\RecalculateMenuHpp;
use App\Models\Ingredient;

class IngredientObserver
{
    public function updated(Ingredient $ingredient): void
    {
        if ($ingredient->wasChanged('avg_cost_k')) {
            RecalculateMenuHpp::dispatch();
        }
    }
}
