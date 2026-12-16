<?php

namespace App\Models;

use App\Observers\IngredientObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(IngredientObserver::class)]
class Ingredient extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'base_unit',
        'pack_label',
        'pack_size',
        'stock_qty',
        'avg_cost_k',
        'min_stock',
        'modifier_tag',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'pack_size' => 'integer',
            'stock_qty' => 'integer',
            'avg_cost_k' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IngredientMovement::class);
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function isBelowMinimum(): bool
    {
        return $this->min_stock > 0 && $this->stock_qty < $this->min_stock;
    }
}
