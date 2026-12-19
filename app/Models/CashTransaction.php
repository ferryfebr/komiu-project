<?php

namespace App\Models;

use App\Observers\CashTransactionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(CashTransactionObserver::class)]
class CashTransaction extends Model
{
    protected $fillable = [
        'cash_account_id',
        'direction',
        'amount',
        'category',
        'description',
        'reference_type',
        'reference_id',
        'balance_after',
        'reversal_of_id',
        'created_by',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'reference_id' => 'integer',
            'balance_after' => 'integer',
            'reversal_of_id' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
