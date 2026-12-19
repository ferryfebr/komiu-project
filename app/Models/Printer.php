<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'location',
        'station',
        'ip',
        'port',
        'paper_width_mm',
        'chars_per_line',
        'is_active',
        'is_backup',
        'is_cashier_bluetooth',
        'last_seen_at',
        'last_status',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'paper_width_mm' => 'integer',
            'chars_per_line' => 'integer',
            'is_active' => 'boolean',
            'is_backup' => 'boolean',
            'is_cashier_bluetooth' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public static function backup(): ?self
    {
        return static::where('is_backup', true)->where('is_active', true)->first();
    }

    public static function cashier(): ?self
    {
        return static::where('is_backup', false)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('station', 'cashier')
                    ->orWhere('name', 'like', '%kasir%');
            })
            ->orderByRaw("case when station = 'cashier' then 0 else 1 end")
            ->first();
    }

    public static function kitchen(): ?self
    {
        return static::where('is_backup', false)
            ->where('is_active', true)
            ->where('station', 'kitchen')
            ->first();
    }

    public static function bar(): ?self
    {
        return static::where('is_backup', false)
            ->where('is_active', true)
            ->where('station', 'bar')
            ->first();
    }

    public static function forStation(string $station): ?self
    {
        return match ($station) {
            'cashier' => static::cashier(),
            'bar' => static::bar(),
            default => static::kitchen(),
        };
    }

    public function isCashier(): bool
    {
        return $this->station === 'cashier';
    }

    public function stationLabel(): string
    {
        return match ($this->station) {
            'cashier' => 'Kasir',
            'kitchen' => 'Kitchen',
            'bar' => 'Bar',
            default => ucfirst((string) $this->station),
        };
    }
}
