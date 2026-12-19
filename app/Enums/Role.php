<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Owner = 'owner';
    case Spv = 'spv';
    case Kasir = 'kasir';
    case Kitchen = 'kitchen';
    case Bar = 'bar';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Owner => 'Owner',
            self::Spv => 'SPV',
            self::Kasir => 'Kasir',
            self::Kitchen => 'Kitchen',
            self::Bar => 'Bar',
        };
    }

    /**
     * Peran yang tampil di grid profil dan masuk dengan PIN 6 digit.
     */
    public function usesProfilePin(): bool
    {
        return in_array($this, [self::Spv, self::Kasir, self::Kitchen, self::Bar], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, string>
     */
    public static function profileValues(): array
    {
        return array_values(array_map(
            fn (self $role) => $role->value,
            array_filter(self::cases(), fn (self $role) => $role->usesProfilePin())
        ));
    }
}
