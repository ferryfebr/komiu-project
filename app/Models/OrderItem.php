<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'menu_item_id',
        'variant_id',
        'name_snapshot',
        'unit_price',
        'unit_hpp',
        'qty',
        'service_type',
        'note',
        'consumption',
        'batch_no',
        'status',
        'void_reason',
        'voided_by',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'unit_hpp' => 'integer',
            'qty' => 'integer',
            'consumption' => 'array',
            'batch_no' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MenuItemVariant::class, 'variant_id');
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }

    public function lineTotal(): int
    {
        return $this->unit_price * $this->qty;
    }
}
