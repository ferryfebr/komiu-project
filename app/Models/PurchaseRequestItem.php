<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequestItem extends Model
{
    protected $fillable = [
        'purchase_request_id',
        'ingredient_id',
        'qty',
        'estimated_cost',
        'received_qty',
        'received_cost',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'estimated_cost' => 'integer',
            'received_qty' => 'integer',
            'received_cost' => 'integer',
        ];
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
