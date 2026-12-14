<?php

namespace Database\Seeders;

use App\Models\Printer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('username', 'owner')->exists()) {
            return;
        }

        User::create([
            'name' => 'Owner Nara',
            'username' => 'owner',
            'email' => 'owner@nara.test',
            'password' => 'owner123',
            'role' => 'owner',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Sinta',
            'username' => 'sinta',
            'email' => 'sinta@nara.test',
            'password' => 'kasir123',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        User::create([
            'name' => 'Budi',
            'username' => 'budi',
            'email' => 'budi@nara.test',
            'password' => 'kasir123',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        $printers = [
            'kasir' => Printer::create([
                'name' => 'Printer Kasir',
                'location' => 'Meja kasir',
                'station' => 'cashier',
                'ip' => '192.168.1.10',
                'port' => 9100,
                'paper_width_mm' => 58,
                'chars_per_line' => 32,
                'is_backup' => false,
                'is_cashier_bluetooth' => true,
            ]),
            'dapur' => Printer::create([
                'name' => 'Printer Dapur',
                'location' => 'Dapur',
                'station' => 'kitchen',
                'ip' => '192.168.1.11',
                'port' => 9100,
                'paper_width_mm' => 80,
                'chars_per_line' => 48,
                'is_backup' => false,
            ]),
        ];

        Setting::put('outlet_name', 'NARA RESTO');
        Setting::put('outlet_address', 'Jl. Tadulako Unit 12, Toili Jaya, Kab. Banggai');
        Setting::put('receipt_footer', 'Terima kasih atas kunjungan Anda');

        $this->call(MenuSeeder::class);
    }
}
