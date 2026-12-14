<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->find($key)?->value ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function qrisImagePath(): ?string
    {
        $path = static::get('qris_image');

        return $path && Storage::disk('public')->exists($path) ? $path : null;
    }

    public static function qrisImageUrl(): ?string
    {
        $path = static::qrisImagePath();

        if (! $path) {
            return null;
        }

        return route('storage.qris.show').'?v='.Storage::disk('public')->lastModified($path);
    }
}
