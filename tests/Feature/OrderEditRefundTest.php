<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderEditRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private MenuItem $food;

    private MenuItem $drink;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11', 'paper_width_mm' => 58]);

        $foodCategory = Category::create(['name' => 'Makanan']);
        $drinkCategory = Category::create(['name' => 'Minuman']);

        $this->food = MenuItem::create(['category_id' => $foodCategory->id, 'name' => 'Nasi Goreng', 'price' => 28000]);
        $this->drink = MenuItem::create(['category_id' => $drinkCategory->id, 'name' => 'Es Teh', 'price' => 8000]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);

        foreach ([$this->owner, $this->kasir] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    private function makeOpenBill(int $qty = 1, string $customer = 'Budi'): Order
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'edit-open-'.uniqid(),
            'type' => 'dine-in',
            'table_label' => '5',
            'customer_name' => $customer,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => $qty]],
        ])->assertOk();

        return Order::latest('id')->firstOrFail();
    }

    private function makePaidOrder(int $qty = 2): Order
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'paid-'.uniqid(),
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Siti',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => $qty]],
        ])->assertOk();

        return Order::latest('id')->firstOrFail();
    }

    public function test_edit_open_bill_kurangi_item_tanpa_cetak_tiket_dapur(): void
    {
        $order = $this->makeOpenBill(2);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $this->actingAs($this->kasir)->putJson("/pos/order/{$order->id}", [
            'items' => [
                ['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 1, 'note' => null],
            ],
        ])->assertOk()->assertJsonPath('total', 28000);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'open', 'total' => 28000]);
        $this->assertDatabaseHas('order_items', ['id' => $item->id, 'qty' => 1, 'status' => 'active']);
        $this->assertDatabaseMissing('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen_add']);
    }

    public function test_edit_open_bill_tambah_item_baru_dan_dapur_hanya_cetak_tambahan(): void
    {
        $order = $this->makeOpenBill(1);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $this->actingAs($this->kasir)->putJson("/pos/order/{$order->id}", [
            'items' => [
                ['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 1, 'note' => null],
                ['menu_item_id' => $this->drink->id, 'qty' => 2, 'note' => 'tanpa es'],
            ],
        ])->assertOk()->assertJsonPath('total', 44000);

        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen_add', 'batch_no' => 2]);

        $job = $order->printJobs()->where('type', 'kitchen_add')->firstOrFail();
        $payload = base64_decode($job->payload);

        $this->assertStringContainsString('TAMBAHAN', $payload);
        $this->assertStringContainsString('ES TEH', $payload);
        $this->assertStringNotContainsString('NASI GORENG', $payload);
    }

    public function test_edit_open_bill_yang_hanya_mengurangi_tidak_mengirim_payload_cetak(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        $order = $this->makeOpenBill(2);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        // Tiket dapur batch 1 dari pembuatan open bill sengaja dibiarkan pending.
        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen', 'status' => 'pending']);

        $response = $this->actingAs($this->kasir)->putJson("/pos/order/{$order->id}", [
            'items' => [
                ['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 1, 'note' => null],
            ],
        ])->assertOk()->assertJsonPath('total', 28000);

        // Tidak ada trigger cetak baru, dan tiket dapur lama tidak boleh ikut terkirim ulang.
        $this->assertNull($response->json('printbridge'));
        $this->assertDatabaseMissing('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen_add']);
    }

    public function test_edit_open_bill_tambah_dan_kurangi_hanya_mencetak_item_tambahan(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        $order = $this->makeOpenBill(2);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $response = $this->actingAs($this->kasir)->putJson("/pos/order/{$order->id}", [
            'items' => [
                ['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 1, 'note' => null],
                ['menu_item_id' => $this->drink->id, 'qty' => 1, 'note' => null],
            ],
        ])->assertOk();

        $jobs = $response->json('printbridge.jobs');
        $this->assertCount(1, $jobs);
        $this->assertSame('kitchen_add', $jobs[0]['type']);

        $payload = base64_decode($jobs[0]['payload']);
        $this->assertStringContainsString('ES TEH', $payload);
        $this->assertStringNotContainsString('NASI GORENG', $payload);
    }

    public function test_edit_open_bill_tidak_boleh_menghapus_semua_item(): void
    {
        $order = $this->makeOpenBill(1);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $this->actingAs($this->kasir)->putJson("/pos/order/{$order->id}", [
            'items' => [
                ['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 0],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'open', 'total' => 28000]);
    }

    public function test_refund_transaksi_lunas_mengurangi_total_dan_mencatat_refund(): void
    {
        $order = $this->makePaidOrder(2);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $this->assertSame(56000, (int) DailySummary::where('date', now()->toDateString())->firstOrFail()->revenue);
        $jobsBefore = $order->printJobs()->count();

        $this->actingAs($this->kasir)->post("/orders/{$order->id}/refund", [
            'reason' => 'Salah input menu',
            'items' => [['id' => $item->id, 'qty' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();

        $this->assertSame('paid', $order->status);
        $this->assertSame(56000, (int) $order->original_total);
        $this->assertSame(28000, (int) $order->refund_total);
        $this->assertSame(28000, (int) $order->total);
        $this->assertDatabaseHas('order_refunds', ['order_id' => $order->id, 'amount' => 28000, 'reason' => 'Salah input menu']);
        $this->assertSame(28000, (int) DailySummary::where('date', now()->toDateString())->firstOrFail()->revenue);

        // Refund sebagai laporan saja, tidak mencetak tiket batal.
        $this->assertSame($jobsBefore, $order->printJobs()->count());
        $this->assertDatabaseMissing('print_jobs', ['order_id' => $order->id, 'type' => 'void']);
    }

    public function test_refund_selalu_dicatat_tunai_walau_pembayaran_awal_qris(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'paid-qris-'.uniqid(),
            'type' => 'takeaway',
            'queue_no' => '9',
            'customer_name' => 'Siti',
            'pay' => true,
            'method' => 'qris',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 2]],
        ])->assertOk();

        $order = Order::latest('id')->firstOrFail();
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $this->actingAs($this->kasir)->post("/orders/{$order->id}/refund", [
            'reason' => 'Salah input menu',
            'items' => [['id' => $item->id, 'qty' => 1]],
        ])->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'kas keluar tunai'));

        $this->assertDatabaseHas('order_refunds', [
            'order_id' => $order->id,
            'amount' => 28000,
            'method' => 'cash',
        ]);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'method' => 'qris']);
        $this->assertSame(28000, (int) $order->fresh()->refund_total);
    }

    public function test_refund_ditolak_bila_shift_transaksi_sudah_ditutup(): void
    {
        $order = $this->makePaidOrder(1);
        $item = $order->items()->where('status', 'active')->firstOrFail();

        $order->shift->update(['closed_at' => now()]);

        $this->actingAs($this->kasir)->post("/orders/{$order->id}/refund", [
            'reason' => 'Koreksi',
            'items' => [['id' => $item->id, 'qty' => 0]],
        ])->assertSessionHasErrors('shift');

        $this->assertSame(28000, (int) $order->fresh()->total);
    }

    public function test_tutup_shift_diblokir_bila_masih_ada_open_bill(): void
    {
        $this->makeOpenBill(1);

        $this->actingAs($this->kasir)->post('/shift/close', ['closing_cash' => 100000])
            ->assertSessionHasErrors('shift');

        $this->actingAs($this->owner)->postJson('/pos/order', [
            'idempotency_key' => 'owner-open-'.uniqid(),
            'type' => 'dine-in',
            'table_label' => '9',
            'customer_name' => 'Pelanggan Owner',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->actingAs($this->owner)->post('/shift/close', ['closing_cash' => 100000])
            ->assertSessionHasErrors('shift');
    }

    public function test_dashboard_filter_open_bill_dan_refund(): void
    {
        $this->makeOpenBill(2);
        $paid = $this->makePaidOrder(2);
        $item = $paid->items()->where('status', 'active')->firstOrFail();

        $this->actingAs($this->owner)->post("/orders/{$paid->id}/refund", [
            'reason' => 'Salah input',
            'items' => [['id' => $item->id, 'qty' => 1]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('dashboard', ['range' => 'today', 'status' => 'open']))
            ->assertOk()
            ->assertSee('56.000');

        $this->actingAs($this->owner)->get(route('dashboard', ['range' => 'today', 'status' => 'refund']))
            ->assertOk()
            ->assertSee('28.000');

        $this->actingAs($this->owner)->get(route('dashboard', ['range' => 'today', 'status' => 'all']))
            ->assertOk()
            ->assertSee('84.000');
    }

    public function test_halaman_pesanan_dan_selesai_menonjolkan_nama_customer(): void
    {
        $open = $this->makeOpenBill(1, 'Budi Open');
        $paid = $this->makePaidOrder(1);

        $this->actingAs($this->kasir)->get('/orders')
            ->assertOk()
            ->assertSee('Budi Open')
            ->assertSee('Edit Pesanan');

        $this->actingAs($this->kasir)->get('/orders/completed')
            ->assertOk()
            ->assertSee('Siti')
            ->assertSee('Total Asli')
            ->assertSee('Refund')
            ->assertSee('Net');
    }
}
