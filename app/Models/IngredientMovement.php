<?php

namespace App\Models;

use App\Observers\IngredientMovementObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(IngredientMovementObserver::class)]
class IngredientMovement extends Model
{
    protected $fillable = [
        'ingredient_id',
        'type',
        'qty_delta',
        'stock_after',
        'unit_cost_k',
        'reason',
        'order_id',
        'order_item_id',
        'purchase_request_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'qty_delta' => 'integer',
            'stock_after' => 'integer',
            'unit_cost_k' => 'integer',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
