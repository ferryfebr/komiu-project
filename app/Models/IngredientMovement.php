<?php

namespace App\Models;

use App\Observers\IngredientMovementObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(IngredientMovementObserver::class)]
class IngredientMovement extends Model
{
    public const USAGE_REASONS = [
        'test' => 'Test / percobaan',
        'rusak' => 'Rusak / tidak layak',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'ingredient_id',
        'type',
        'usage_category',
        'qty_delta',
        'stock_after',
        'unit_cost_k',
        'reason',
        'reversal_of_id',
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
            'reversal_of_id' => 'integer',
        ];
    }

    public static function usageLabel(?string $category): string
    {
        if (! $category) {
            return 'Pemakaian';
        }

        return self::USAGE_REASONS[$category] ?? ucfirst((string) $category);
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

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }
}
