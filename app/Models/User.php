<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'is_active',
        'pin_hash',
        'last_login_at',
    ];

    protected $attributes = [
        'role' => 'kasir',
        'is_active' => true,
    ];

    protected $hidden = [
        'password',
        'pin_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function isKasir(): bool
    {
        return $this->role === Role::Kasir;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function isSpv(): bool
    {
        return $this->role === Role::Spv;
    }

    public function isKitchen(): bool
    {
        return $this->role === Role::Kitchen;
    }

    public function isBar(): bool
    {
        return $this->role === Role::Bar;
    }

    /**
     * Apakah akun ini masuk dengan grid profil + PIN 6 digit.
     */
    public function usesProfilePin(): bool
    {
        return (bool) $this->role?->usesProfilePin();
    }

    public function hasPin(): bool
    {
        return filled($this->pin_hash);
    }

    public function setPin(string $pin): void
    {
        $this->pin_hash = Hash::make($pin);
    }

    public function verifyPin(string $pin): bool
    {
        return $this->hasPin() && Hash::check($pin, $this->pin_hash);
    }

    public function hasPermission(string $permission): bool
    {
        $map = config('permissions.map', []);
        $roles = $map[$permission] ?? [];

        return in_array($this->role?->value, $roles, true);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function shifts()
    {
        return $this->hasMany(Shift::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'cashier_id');
    }

    public function activeShift(): ?Shift
    {
        return $this->shifts()->whereNull('closed_at')->latest('opened_at')->first();
    }
}
