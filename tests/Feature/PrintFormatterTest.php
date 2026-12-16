<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\PrintFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintFormatterTest extends TestCase
{
    use RefreshDatabase;

    private Printer $cashier;

    private Printer $kitchen;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put('outlet_name', 'Komiu Project');
        Setting::put('receipt_footer', 'Terima kasih');

        $this->cashier = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1', 'chars_per_line' => 32]);
        $this->kitchen = Printer::create(['name' => 'Dapur', 'station' => 'kitchen', 'ip' => '10.0.0.2', 'chars_per_line' => 32]);

        $user = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $this->order = Order::create([
            'order_no' => 'A-FMT-1', 'type' => 'dine-in', 'table_label' => '12', 'status' => 'paid',
            'subtotal' => 123456, 'total' => 123456,
            'cashier_id' => $user->id, 'shift_id' => Shift::create([
                'user_id' => $user->id, 'opening_cash' => 0, 'opened_at' => now(),
            ])->id,
            'idempotency_key' => 'fmt-1', 'opened_at' => now(), 'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'menu_item_id' => MenuItem::create([
                'category_id' => Category::create(['name' => 'Makanan'])->id,
                'name' => 'Ayam',
                'price' => 123456,
            ])->id,
            'name_snapshot' => 'Ayam Goreng Spesial Sambal Matah Extra Pedas Dengan Nasi Tambah Dan Lalapan Lengkap',
            'unit_price' => 123456,
            'qty' => 1,
            'note' => 'tanpa pedas',
            'batch_no' => 1,
            'status' => 'active',
        ]);

        Payment::create([
            'order_id' => $this->order->id, 'method' => 'cash', 'amount' => 123456,
            'cash_received' => 150000, 'change_amount' => 26544,
            'received_by' => $user->id, 'paid_at' => now(),
        ]);
    }

    public function test_struk_membungkus_nama_panjang_tanpa_terpotong(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $this->assertStringContainsString('Ayam Goreng Spesial', $raw);
        $this->assertStringContainsString('Sambal Matah', $raw);
        $this->assertStringContainsString('Lalapan', $raw);
        $this->assertStringContainsString('Lengkap', $raw);
        $this->assertStringContainsString('TOTAL', $raw);
        $this->assertStringContainsString('Tunai', $raw);
        $this->assertStringContainsString('Kembali', $raw);
        $this->assertMatchesRegularExpression('/Bayar\s+150\.000/', $raw);
        $this->assertMatchesRegularExpression('/Kembali\s+26\.544/', $raw);
        $this->assertStringContainsString('Kasir: Kasir', $raw);
        $this->assertStringContainsString('Meja        : 12', $raw);
        $this->assertStringContainsString('KOMIU PROJECT', $raw);
        $this->assertStringContainsString('Terima kasih', $raw);
        $this->assertStringContainsString('created by MasakSeni', $raw);
        $this->assertStringNotContainsString('@narafitnessresto', $raw);
    }

    public function test_tiket_dapur_tanpa_harga_dan_huruf_besar(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->kitchen)->kitchen(
            $this->order->fresh(['items', 'cashier']),
            $this->order->items,
        ));

        $this->assertStringContainsString('DAPUR', $raw);
        $this->assertStringContainsString('AYAM GORENG', $raw);
        $this->assertStringContainsString('SPESIAL', $raw);
        $this->assertStringContainsString('>> TANPA PEDAS', $raw);
        $this->assertStringNotContainsString('123.456', $raw);
        $this->assertStringNotContainsString('Batch', $raw);
        $this->assertStringContainsString("\x1D\x21\x11", $raw); // font 2x
        $this->assertStringContainsString("\x1D\x56\x00", $raw);
    }

    public function test_tiket_dapur_menandai_penambahan_dan_perubahan(): void
    {
        $order = $this->order->fresh(['items', 'cashier']);

        $item = $order->items->first();
        $item->kitchen_label = 'PERUBAHAN';

        $raw = base64_decode(PrintFormatter::for($this->kitchen)->kitchen(
            $order,
            collect([$item]),
            'kitchen_add',
        ));

        $this->assertStringContainsString('PERUBAHAN', $raw);
    }

    public function test_struk_takeaway_menampilkan_antrian_dan_bayar_tanpa_cash_received(): void
    {
        $this->order->update(['type' => 'takeaway', 'table_label' => null, 'queue_no' => 'A-7']);
        Payment::query()->delete();
        Payment::create([
            'order_id' => $this->order->id, 'method' => 'cash', 'amount' => 123456,
            'cash_received' => null, 'change_amount' => 0,
            'received_by' => $this->order->cashier_id, 'paid_at' => now(),
        ]);

        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $this->assertStringContainsString('Antrian     : A-7', $raw);
        $this->assertStringNotContainsString('Meja        :', $raw);
        $this->assertMatchesRegularExpression('/Bayar\s+123\.456/', $raw);
        $this->assertStringNotContainsString('Kembali', $raw);
    }

    public function test_struk_order_batal_berstatus_batal(): void
    {
        $this->order->update(['status' => 'void']);

        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $this->assertStringContainsString('Status: BATAL', $raw);
    }

    public function test_nama_panjang_dibungkus_ke_baris_berikutnya(): void
    {
        $raw = base64_decode(PrintFormatter::for($this->cashier)->receipt(
            $this->order->fresh(['items', 'payments', 'cashier']),
            $this->order->items,
            $this->order->payments,
        ));

        $lines = array_values(array_filter(
            preg_split('/\r\n|\r|\n/', $raw),
            fn ($line) => str_contains($line, 'Ayam') || str_contains($line, 'Spesial') || str_contains($line, 'Sambal')
        ));

        $this->assertNotEmpty($lines);
        $this->assertStringContainsString('Ayam Goreng Spesial', $lines[0]);
        $this->assertStringContainsString('Sambal', $lines[1] ?? '');
    }
}
