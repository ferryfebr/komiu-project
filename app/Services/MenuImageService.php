<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MenuImageService
{
    public const MAX_DIMENSION = 600;

    public const QUALITY = 55;

    public const TARGET_BYTES = 70000;

    /**
     * Simpan gambar menu yang sudah dikompres otomatis (resize maks. 800px,
     * WebP/JPEG kualitas 70, metadata/EXIF hilang karena gambar di-encode ulang).
     */
    public function store(UploadedFile $file): string
    {
        $contents = @file_get_contents($file->getRealPath());
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if (! $source) {
            throw ValidationException::withMessages([
                'image' => 'Gambar menu tidak bisa dibaca. Gunakan JPG, PNG, atau WebP.',
            ]);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_DIMENSION / max(1, $width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $useWebp = function_exists('imagewebp');
        $extension = $useWebp ? 'webp' : 'jpg';
        $path = 'menu/'.Str::uuid().'.'.$extension;

        $binary = '';
        foreach ([self::QUALITY, 45, 35, 25, 18] as $quality) {
            ob_start();
            if ($useWebp) {
                imagewebp($canvas, null, $quality);
            } else {
                imagejpeg($canvas, null, $quality);
            }
            $candidate = (string) ob_get_clean();

            if ($candidate !== '' && ($binary === '' || strlen($candidate) < strlen($binary))) {
                $binary = $candidate;
            }

            if ($candidate !== '' && strlen($candidate) <= self::TARGET_BYTES) {
                $binary = $candidate;
                break;
            }
        }

        imagedestroy($source);
        imagedestroy($canvas);

        if ($binary === '') {
            throw ValidationException::withMessages([
                'image' => 'Gagal mengompres gambar menu.',
            ]);
        }

        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    public function delete(?string $path): void
    {
        if (filled($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
