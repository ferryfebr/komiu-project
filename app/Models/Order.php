<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_no',
        'table_label',
        'queue_no',
        'customer_name',
        'type',
        'status',
        'subtotal',
        'total',
        'original_total',
        'refund_total',
        'discount_type',
        'discount_value',
        'discount_amount',
        'discount_reason',
        'discount_by',
        'cashier_id',
        'shift_id',
        'idempotency_key',
        'opened_at',
        'paid_at',
        'voided_at',
        'void_reason',
        'voided_by',
        'void_approved_by',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'total' => 'integer',
            'original_total' => 'integer',
            'refund_total' => 'integer',
            'discount_value' => 'integer',
            'discount_amount' => 'integer',
            'discount_by' => 'integer',
            'opened_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function activeItems(): HasMany
    {
        return $this->items()->where('status', 'active');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'open' => 'Terbuka',
            'paid' => 'Lunas',
            'void' => 'Batal',
            default => $this->status,
        };
    }

    public function hasDiscount(): bool
    {
        return (int) $this->discount_amount > 0;
    }

    public function serviceTypeLabel(?string $serviceType): string
    {
        $type = $serviceType ?: $this->type;

        return $type === 'takeaway' ? 'Take Away' : 'Dine In';
    }
}
