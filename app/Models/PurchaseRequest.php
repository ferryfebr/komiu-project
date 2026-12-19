<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    protected $fillable = [
        'station',
        'requested_by',
        'status',
        'note',
        'rejected_reason',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'received_by',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function stationLabel(): string
    {
        return match ($this->station) {
            'kitchen' => 'Kitchen',
            'bar' => 'Bar',
            default => ucfirst((string) $this->station),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu persetujuan',
            'approved' => 'Disetujui, siap dibeli',
            'rejected' => 'Ditolak',
            'received' => 'Barang diterima',
            default => ucfirst((string) $this->status),
        };
    }

    public function estimatedTotal(): int
    {
        return (int) $this->items->sum('estimated_cost');
    }
}
