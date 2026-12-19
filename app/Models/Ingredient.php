<?php

namespace App\Models;

use App\Observers\IngredientObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(IngredientObserver::class)]
class Ingredient extends Model
{
    use SoftDeletes;

    public const STATIONS = ['kitchen', 'bar', 'shared'];

    protected $fillable = [
        'name',
        'station',
        'is_dummy',
        'base_unit',
        'pack_label',
        'pack_size',
        'stock_qty',
        'avg_cost_k',
        'min_stock',
        'modifier_tag',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'pack_size' => 'integer',
            'stock_qty' => 'integer',
            'avg_cost_k' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
            'is_dummy' => 'boolean',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IngredientMovement::class);
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function isBelowMinimum(): bool
    {
        return $this->min_stock > 0 && $this->stock_qty < $this->min_stock;
    }

    public function isShared(): bool
    {
        return $this->station === 'shared';
    }

    public function stationLabel(): string
    {
        return match ($this->station) {
            'kitchen' => 'Kitchen',
            'bar' => 'Bar',
            'shared' => 'Shared',
            default => ucfirst((string) $this->station),
        };
    }

    public function scopeForStation(Builder $query, string $station): Builder
    {
        return $query->whereIn('station', [$station, 'shared']);
    }

    /**
     * Tampilkan stok dalam kemasan, misal 5000 g = 1 pack.
     */
    public function packEquivalent(int|float $qty): string
    {
        if (! $this->pack_label || $this->pack_size <= 0) {
            return '';
        }

        $packs = $qty / $this->pack_size;

        return number_format($packs, fmod((float) $qty, (float) $this->pack_size) == 0.0 ? 0 : 2, ',', '.').' '.$this->pack_label;
    }
}
