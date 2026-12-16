<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModifierOptionEffect extends Model
{
    protected $fillable = [
        'option_id',
        'mode',
        'target_tag',
        'target_ingredient_id',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
        ];
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ModifierOption::class, 'option_id');
    }

    public function targetIngredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'target_ingredient_id');
    }

    public function replacementIngredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'value');
    }
}
