<?php

namespace Database\Seeders;

use App\Models\Printer;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Printer::create([
            'name' => 'Printer Kasir',
            'location' => 'Meja kasir',
            'station' => 'cashier',
            'ip' => '192.168.1.10',
            'port' => 9100,
            'paper_width_mm' => 58,
            'chars_per_line' => 32,
            'is_backup' => false,
            'is_cashier_bluetooth' => true,
        ]);

        Printer::create([
            'name' => 'Printer Dapur',
            'location' => 'Dapur',
            'station' => 'kitchen',
            'ip' => '192.168.1.11',
            'port' => 9100,
            'paper_width_mm' => 58,
            'chars_per_line' => 32,
            'is_backup' => false,
        ]);

        Setting::put('outlet_name', 'Komiu Project');
        Setting::put('outlet_address', '');
        Setting::put('receipt_footer', '');

        $this->call([
            AccountSeeder::class,
            MenuSeeder::class,
        ]);
    }
}
