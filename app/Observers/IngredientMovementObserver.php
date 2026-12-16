<?php

namespace App\Observers;

use App\Models\IngredientMovement;

class IngredientMovementObserver
{
    public function updating(IngredientMovement $movement): bool
    {
        return false;
    }

    public function deleting(IngredientMovement $movement): bool
    {
        return false;
    }
}
