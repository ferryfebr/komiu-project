<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItemModifierGroup extends Model
{
    protected $fillable = [
        'menu_item_id',
        'group_id',
        'variant_ids',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'variant_ids' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'group_id');
    }
}
