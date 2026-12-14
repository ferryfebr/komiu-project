<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'price',
        'hpp',
        'price_tanpa_nasi',
        'hpp_tanpa_nasi',
        'is_available',
        'track_stock',
        'stock_qty',
        'low_stock_threshold',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'hpp' => 'integer',
            'price_tanpa_nasi' => 'integer',
            'hpp_tanpa_nasi' => 'integer',
            'is_available' => 'boolean',
            'track_stock' => 'boolean',
            'stock_qty' => 'integer',
            'low_stock_threshold' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function isSoldOut(): bool
    {
        return ! $this->is_available || ($this->track_stock && (int) $this->stock_qty <= 0);
    }

    public const PORTION_TANPA_NASI = 'tanpa_nasi';

    public const TANPA_NASI_DISCOUNT = 5000;

    /**
     * Harga jual untuk porsi tertentu. Porsi "tanpa nasi" memakai harga khusus
     * bila diisi, atau otomatis lebih murah TANPA_NASI_DISCOUNT dari harga dasar.
     */
    public function priceForPortion(?string $portion, ?int $basePrice = null): int
    {
        $base = $basePrice ?? (int) $this->price;

        if ($portion === self::PORTION_TANPA_NASI) {
            return $this->price_tanpa_nasi !== null
                ? (int) $this->price_tanpa_nasi
                : max(0, $base - self::TANPA_NASI_DISCOUNT);
        }

        return $base;
    }

    /**
     * HPP untuk porsi tertentu. "Tanpa nasi" memakai HPP khusus bila diisi,
     * jika tidak maka memakai HPP dasar.
     */
    public function hppForPortion(?string $portion, ?int $baseHpp = null): ?int
    {
        $base = $baseHpp ?? $this->hpp;

        if ($portion === self::PORTION_TANPA_NASI) {
            return $this->hpp_tanpa_nasi ?? $base;
        }

        return $base;
    }
}
