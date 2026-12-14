<?php

namespace App\Services;

/**
 * Konversi gambar (PNG/JPEG) menjadi perintah ESC/POS raster (GS v 0),
 * hitam-putih via threshold. Hasil: bytes siap ditulis ke printer.
 */
class EscposLogo
{
    /**
     * @param  string  $path  path file gambar
     * @param  int  $maxWidth  lebar maksimum dalam dot (mis. 384 untuk 58mm)
     * @param  int  $threshold  0-255; piksel lebih gelap dari ini jadi hitam
     */
    public static function raster(string $path, int $maxWidth = 384, int $threshold = 160): string
    {
        if (! is_file($path)) {
            return '';
        }

        $info = @getimagesize($path);
        if (! $info) {
            return '';
        }

        $src = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => null,
        };

        if (! $src) {
            return '';
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);

        $targetW = min($maxWidth, $srcW);
        $targetH = max(1, (int) round($srcH * ($targetW / $srcW)));

        $dst = imagecreatetruecolor($targetW, $targetH);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);
        imagedestroy($src);

        // Bangun bitmap monokrom per blok 8 dot vertikal.
        $bytesPerRow = intdiv($targetW + 7, 8);
        $bitmap = '';

        for ($y = 0; $y < $targetH; $y++) {
            for ($bx = 0; $bx < $bytesPerRow; $bx++) {
                $byte = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $x = $bx * 8 + $bit;
                    $luma = 255;
                    if ($x < $targetW) {
                        $rgb = imagecolorat($dst, $x, $y);
                        $r = ($rgb >> 16) & 0xFF;
                        $g = ($rgb >> 8) & 0xFF;
                        $b = $rgb & 0xFF;
                        $luma = (int) (($r * 0.3) + ($g * 0.59) + ($b * 0.11));
                    }
                    if ($luma < $threshold) {
                        $byte |= (0x80 >> $bit);
                    }
                }
                $bitmap .= chr($byte);
            }
        }

        imagedestroy($dst);

        $xL = chr($bytesPerRow & 0xFF);
        $xH = chr(($bytesPerRow >> 8) & 0xFF);
        $yL = chr($targetH & 0xFF);
        $yH = chr(($targetH >> 8) & 0xFF);

        // GS v 0 m xL xH yL yH  + bitmap
        return "\x1D\x76\x30\x00".$xL.$xH.$yL.$yH.$bitmap;
    }
}
