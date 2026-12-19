<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'image_path',
        'is_dummy',
        'price',
        'hpp',
        'hpp_source',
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
            'hpp_source' => 'string',
            'is_available' => 'boolean',
            'is_dummy' => 'boolean',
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

    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    public function recipe(): HasOne
    {
        return $this->hasOne(Recipe::class)->whereNull('variant_id');
    }

    public function modifierGroupLinks(): HasMany
    {
        return $this->hasMany(MenuItemModifierGroup::class);
    }

    public function discount(): HasOne
    {
        return $this->hasOne(MenuDiscount::class)->where('is_active', true);
    }

    public function priceAfterDiscount(int $basePrice, ?MenuDiscount $discount = null): int
    {
        $active = $discount ?? $this->discount;

        return $active ? $active->applyTo($basePrice) : max(0, $basePrice);
    }

    public function isSoldOut(): bool
    {
        return ! $this->is_available || ($this->track_stock && (int) $this->stock_qty <= 0);
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path || ! Storage::disk('public')->exists($this->image_path)) {
            return null;
        }

        $version = $this->updated_at?->timestamp ?? 0;

        return route('menu.image', $this).'?v='.$version;
    }
}
