<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SecurePin implements ValidationRule
{
    /**
     * PIN 6 digit yang terlalu mudah ditebak (berurutan atau berulang).
     *
     * @var array<int, string>
     */
    private const COMMON = [
        '012345', '123456', '234567', '345678', '456789',
        '987654', '876543', '765432', '654321', '543210',
        '123123', '112233', '121212', '131313', '101010',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = (string) $value;

        if (! preg_match('/^\d{6}$/', $pin)) {
            $fail('PIN harus terdiri dari 6 digit angka.');

            return;
        }

        if (count(array_unique(str_split($pin))) === 1) {
            $fail('PIN tidak boleh memakai angka yang sama semua.');

            return;
        }

        if (in_array($pin, self::COMMON, true)) {
            $fail('PIN tidak boleh berurutan atau terlalu mudah ditebak.');
        }
    }
}
