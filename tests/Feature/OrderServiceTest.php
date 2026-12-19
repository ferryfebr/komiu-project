<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private MenuItem $menu;

    private MenuItemVariant $variant;

    private OrderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1']);
        Printer::create(['name' => 'Dapur', 'station' => 'kitchen', 'ip' => '10.0.0.2']);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $category = Category::create(['name' => 'Makanan']);
        $this->menu = MenuItem::create([
            'category_id' => $category->id,
            'name' => 'Ayam Goreng',
            'price' => 25000,
            'track_stock' => true,
            'stock_qty' => 5,
        ]);
        $this->variant = MenuItemVariant::create([
            'menu_item_id' => $this->menu->id,
            'name' => 'Sambal Matah',
            'price' => 30000,
        ]);

        $this->service = app(OrderService::class);
    }

    public function test_idempotency_mengembalikan_order_yang_sama(): void
    {
        $payload = $this->payload('key-1');

        $first = $this->service->create($this->kasir, $payload);
        $second = $this->service->create($this->kasir, $payload);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Order::count());
    }

    public function test_idempotency_user_lain_ditolak(): void
    {
        $this->service->create($this->kasir, $this->payload('key-2'));

        $this->expectException(ValidationException::class);
        $this->service->create($this->owner, $this->payload('key-2'));
    }

    public function test_stok_berkurang_saat_order(): void
    {
        $this->service->create($this->kasir, $this->payload('key-3', qty: 2));

        $this->assertSame(3, $this->menu->fresh()->stock_qty);
    }

    public function test_stok_tidak_cukup_ditolak(): void
    {
        $this->menu->update(['stock_qty' => 1]);

        $this->expectException(ValidationException::class);
        $this->service->create($this->kasir, $this->payload('key-4', qty: 2));
    }

    public function test_varian_menentukan_harga_dan_nama(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-5', variantId: $this->variant->id));

        $item = $order->items->first();

        $this->assertSame(30000, $item->unit_price);
        $this->assertStringContainsString('Sambal Matah', $item->name_snapshot);
        $this->assertSame(30000, $order->total);
    }

    public function test_pay_tunai_menghitung_kembalian(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-6'));

        $payment = $this->service->pay($order, $this->kasir, 'cash', 50000);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(25000, $payment->change_amount);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'method' => 'cash', 'change_amount' => 25000]);
    }

    public function test_pay_tunai_kurang_ditolak(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-7'));

        $this->expectException(ValidationException::class);
        $this->service->pay($order, $this->kasir, 'cash', 1000);
    }

    public function test_pay_order_tidak_terbuka_ditolak(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-8'));
        $this->service->pay($order, $this->kasir, 'qris');

        $this->expectException(ValidationException::class);
        $this->service->pay($order->fresh(), $this->kasir, 'qris');
    }

    public function test_void_mengembalikan_stok(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-9', qty: 2));
        $this->assertSame(3, $this->menu->fresh()->stock_qty);

        $this->service->void($order->fresh(), $this->owner, 'salah input');

        $this->assertSame(5, $this->menu->fresh()->stock_qty);
        $this->assertSame('void', $order->fresh()->status);
        $this->assertSame(0, $order->items()->where('status', 'active')->count());
    }

    public function test_void_setelah_bayar_oleh_kasir_ditolak(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-10'));
        $this->service->pay($order, $this->kasir, 'qris');

        $this->expectException(ValidationException::class);
        $this->service->void($order->fresh(), $this->kasir, 'koreksi');
    }

    public function test_void_dua_kali_ditolak(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-11'));
        $this->service->void($order->fresh(), $this->owner, 'batal');

        $this->expectException(ValidationException::class);
        $this->service->void($order->fresh(), $this->owner, 'batal lagi');
    }

    public function test_tambah_item_menolak_order_tidak_terbuka(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-12'));
        $this->service->pay($order, $this->kasir, 'qris');

        $this->expectException(ValidationException::class);
        $this->service->addItems($order->fresh(), $this->kasir, [
            ['menu_item_id' => $this->menu->id, 'qty' => 1],
        ]);
    }

    public function test_tambah_item_tanpa_baris_ditolak(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-13'));

        $this->expectException(ValidationException::class);
        $this->service->addItems($order, $this->kasir, []);
    }

    public function test_tambah_item_mengurangi_stok_dan_membuat_batch_berikutnya(): void
    {
        $order = $this->service->create($this->kasir, $this->payload('key-14'));

        $updated = $this->service->addItems($order, $this->kasir, [
            ['menu_item_id' => $this->menu->id, 'qty' => 2, 'note' => 'tambah'],
        ]);

        $this->assertSame(2, $this->menu->fresh()->stock_qty);
        $this->assertSame(75000, $updated->total);
        $this->assertSame(2, $updated->items()->max('batch_no'));
        $this->assertDatabaseHas('print_jobs', [
            'order_id' => $order->id,
            'type' => 'kitchen_add',
            'batch_no' => 2,
        ]);
    }

    private function payload(string $key, int $qty = 1, ?int $variantId = null): array
    {
        return [
            'idempotency_key' => $key,
            'type' => 'dine-in',
            'table_label' => '12',
            'customer_name' => 'Budi',
            'items' => [[
                'menu_item_id' => $this->menu->id,
                'variant_id' => $variantId,
                'qty' => $qty,
                'note' => 'tanpa pedas',
            ]],
        ];
    }
}
