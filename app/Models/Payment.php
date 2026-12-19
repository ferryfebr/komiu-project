<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = ['cash', 'qris', 'transfer', 'debit'];

    protected $fillable = [
        'order_id',
        'method',
        'amount',
        'cash_received',
        'change_amount',
        'reference',
        'received_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'cash_received' => 'integer',
            'change_amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public static function methodOptions(): array
    {
        return [
            'cash' => 'Tunai',
            'qris' => 'QRIS',
            'transfer' => 'Transfer',
            'debit' => 'Debit',
        ];
    }

    public static function methodLabel(?string $method): string
    {
        if ($method === null || $method === '') {
            return '-';
        }

        return self::methodOptions()[$method] ?? ucfirst($method);
    }
}
