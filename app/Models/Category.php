<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use SoftDeletes;

    public const STATIONS = ['bar', 'kitchen'];

    public const BAR_CATEGORIES = ['Minuman', 'Bakery', 'Additional', 'Dessert'];

    public const KITCHEN_CATEGORIES = ['Makanan Berat', 'Cemilan'];

    protected $fillable = [
        'name',
        'station',
        'printer_id',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function stationLabel(): string
    {
        return match ($this->station) {
            'bar' => 'Bar',
            'kitchen' => 'Kitchen',
            default => ucfirst((string) $this->station),
        };
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
