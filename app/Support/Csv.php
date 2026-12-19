<?php

namespace App\Support;

class Csv
{
    /**
     * Cegah CSV/formula injection untuk sel berbasis teks.
     */
    public static function safe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
