<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    protected $fillable = [
        'uuid',
        'order_id',
        'printer_id',
        'type',
        'batch_no',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'claimed_by',
        'lease_expires_at',
        'printed_at',
        'last_error',
        'is_reprint',
        'reprint_of_id',
        'dedupe_key',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'batch_no' => 'integer',
            'is_reprint' => 'boolean',
            'next_attempt_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'receipt' => 'Struk',
            'kitchen' => 'Tiket dapur',
            'kitchen_add' => 'Tiket tambahan',
            'void' => 'Tiket batal',
            'test' => 'Test print',
            default => $this->type,
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu cetak',
            'claimed' => 'Sedang dicetak',
            'printed' => 'Tercetak',
            'failed' => 'Gagal cetak',
            'cancelled' => 'Dibatalkan',
            default => $this->status,
        };
    }
}
