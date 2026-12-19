<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuDiscount extends Model
{
    protected $fillable = [
        'menu_item_id',
        'type',
        'value',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /**
     * Harga setelah diskon menu (dibulatkan ke Rupiah terdekat, tidak minus).
     */
    public function applyTo(int $price): int
    {
        if (! $this->is_active || $this->value <= 0 || $price <= 0) {
            return max(0, $price);
        }

        if ($this->type === 'percent') {
            $cut = (int) round($price * min(100, $this->value) / 100);

            return max(0, $price - $cut);
        }

        return max(0, $price - min($price, $this->value));
    }

    public function label(): string
    {
        return $this->type === 'percent'
            ? '-'.$this->value.'%'
            : '-Rp'.number_format($this->value, 0, ',', '.');
    }
}
