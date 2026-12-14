<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'menu_item_id',
        'type',
        'qty_delta',
        'stock_after',
        'reason',
        'order_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'qty_delta' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
