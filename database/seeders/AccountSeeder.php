<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AccountSeeder extends Seeder
{
    /**
     * Akun awal untuk setiap role. PIN default sementara: 111111.
     *
     * @return array<int, array{name:string, username:string, password:string, role:string}>
     */
    public static function accounts(): array
    {
        return [
            ['name' => 'Super Admin', 'username' => 'superadmin', 'password' => 'superadmin123', 'role' => 'super_admin'],
            ['name' => 'Owner', 'username' => 'owner', 'password' => 'owner123', 'role' => 'owner'],
            ['name' => 'SPV', 'username' => 'spv', 'password' => 'spv12345', 'role' => 'spv'],
            ['name' => 'Kasir', 'username' => 'kasir', 'password' => 'kasir12345', 'role' => 'kasir'],
            ['name' => 'Kitchen', 'username' => 'kitchen', 'password' => 'kitchen12345', 'role' => 'kitchen'],
            ['name' => 'Bar', 'username' => 'bar', 'password' => 'bar12345', 'role' => 'bar'],
        ];
    }

    public function run(): void
    {
        foreach (self::accounts() as $data) {
            $user = User::firstOrNew(['username' => $data['username']]);

            $user->name = $data['name'];
            $user->password = Hash::make($data['password']);
            $user->role = $data['role'];
            $user->is_active = true;
            $user->setPin('111111');
            $user->save();
        }
    }
}
