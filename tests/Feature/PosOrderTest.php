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

class PosOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private User $kasirLain;

    private User $superAdmin;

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
        $this->kasirLain = User::create(['name' => 'Kasir B', 'username' => 'kasirb', 'password' => 'password123', 'role' => 'kasir']);
        $this->superAdmin = User::create(['name' => 'Super Admin', 'username' => 'superadmin', 'password' => 'password123', 'role' => 'super_admin']);

        foreach ([$this->owner, $this->kasir, $this->kasirLain] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    public function test_total_dihitung_di_server_dan_submit_idempoten(): void
    {
        $payload = [
            'idempotency_key' => 'key-test-1',
            'type' => 'dine-in',
            'table_label' => '12',
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 2, 'price' => 1],
                ['menu_item_id' => $this->drink->id, 'qty' => 1, 'price' => 1],
            ],
        ];

        $first = $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $first->assertJsonPath('total', 64000);
        $first->assertJsonPath('status', 'open');

        $orderNo = $first->json('order_no');

        $second = $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $second->assertJsonPath('order_no', $orderNo);

        $this->assertSame(1, Order::count());
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseCount('print_jobs', 1);
        $this->assertDatabaseHas('print_jobs', ['type' => 'kitchen']);
    }

    public function test_bayar_tunai_menghitung_kembalian_dan_membuat_struk(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-2',
            'type' => 'takeaway',
            'queue_no' => '7',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 2],
                ['menu_item_id' => $this->drink->id, 'qty' => 1],
            ],
        ])->assertOk();

        $response->assertJsonPath('status', 'paid');
        $response->assertJsonPath('change', 36000);

        $this->assertDatabaseHas('orders', ['status' => 'paid', 'total' => 64000]);
        $this->assertDatabaseHas('payments', ['method' => 'cash', 'amount' => 64000, 'change_amount' => 36000]);
        $this->assertDatabaseHas('print_jobs', ['type' => 'receipt']);
    }

    public function test_open_bill_mencetak_tiket_dapur_terbuka_dan_bisa_tambah_pesanan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-open-bill',
            'type' => 'dine-in',
            'table_label' => '5',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('status', 'open');

        $order = Order::first();

        $this->assertDatabaseCount('print_jobs', 1);
        $this->assertDatabaseHas('print_jobs', ['type' => 'kitchen', 'batch_no' => 1]);
        $this->assertDatabaseMissing('print_jobs', ['type' => 'receipt']);

        $kitchen = $order->printJobs()->where('type', 'kitchen')->first();
        $this->assertStringContainsString('DAPUR', base64_decode($kitchen->payload));

        $this->actingAs($this->kasir)->get('/pos?order='.$order->id)->assertOk()->assertSee('Edit pesanan');
        $this->actingAs($this->kasirLain)->get('/pos?order='.$order->id)->assertForbidden();
        $this->actingAs($this->kasir)->get('/orders')->assertOk()
            ->assertSee('data-order-pay-open', false)
            ->assertSee('order-pay-modal', false)
            ->assertSee('order-receipt-modal', false)
            ->assertSee('order-preview-data', false);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-open-bill-add',
            'order_id' => $order->id,
            'type' => 'dine-in',
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 2]],
        ])->assertOk()
            ->assertJsonPath('total', 44000)
            ->assertJsonPath('order.status', 'open');

        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseHas('print_jobs', ['type' => 'kitchen_add', 'batch_no' => 2]);
        $this->assertDatabaseMissing('print_jobs', ['type' => 'receipt']);

        $kitchenAdd = $order->printJobs()->where('type', 'kitchen_add')->first();
        $decodedAdd = base64_decode($kitchenAdd->payload);
        $this->assertStringContainsString('TAMBAHAN', $decodedAdd);
        $this->assertStringContainsString('ES TEH', $decodedAdd);
        $this->assertStringNotContainsString('NASI GORENG', $decodedAdd);

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/bill")
            ->assertRedirect();

        $this->assertDatabaseHas('print_jobs', ['type' => 'receipt', 'status' => 'pending']);

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/pay", ['method' => 'cash', 'cash_received' => 50000])
            ->assertRedirect();

        $this->assertDatabaseHas('orders', ['status' => 'paid', 'total' => 44000]);
        $this->assertDatabaseHas('payments', ['method' => 'cash', 'amount' => 44000, 'change_amount' => 6000]);
    }

    public function test_open_bill_yang_sudah_lunas_tidak_bisa_dibuka_atau_ditambah(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-closed-order',
            'type' => 'takeaway',
            'queue_no' => '8',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('status', 'paid');

        $order = Order::firstOrFail();

        $this->actingAs($this->kasir)
            ->get('/pos?order='.$order->id)
            ->assertRedirect(route('orders.index'))
            ->assertSessionHasErrors('order');

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-closed-order-add',
            'order_id' => $order->id,
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('order');

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/bill")
            ->assertSessionHasErrors('print');
    }

    public function test_kasir_lain_tidak_bisa_menambah_item_ke_order_kasir_lain(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-owned-order',
            'type' => 'dine-in',
            'table_label' => '2',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::firstOrFail();

        $this->actingAs($this->kasirLain)->postJson('/pos/order', [
            'idempotency_key' => 'key-owned-order-add',
            'order_id' => $order->id,
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 1]],
        ])->assertForbidden();
    }

    public function test_tambah_pesanan_open_bill_tanpa_item_ditolak(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-empty-add',
            'type' => 'dine-in',
            'table_label' => '3',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::firstOrFail();

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-empty-add-2',
            'order_id' => $order->id,
        ])->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_tambah_pesanan_open_bill_dan_bayar_langsung(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-add-pay',
            'type' => 'dine-in',
            'table_label' => '4',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::firstOrFail();

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-add-pay-2',
            'order_id' => $order->id,
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 2]],
        ])->assertOk()
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('total', 44000)
            ->assertJsonPath('change', 6000)
            ->assertJsonPath('order.lines.0.existing', true);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid', 'total' => 44000]);
        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen', 'batch_no' => 1]);
        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen_add', 'batch_no' => 2]);
        $this->assertSame(1, $order->printJobs()->where('type', 'receipt')->count());
    }

    public function test_cetak_bill_berulang_membuat_job_struk_baru(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bill-repeat',
            'type' => 'dine-in',
            'table_label' => '6',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::firstOrFail();
        $before = $order->printJobs()->where('type', 'receipt')->count();

        $this->actingAs($this->kasir)->post("/orders/{$order->id}/bill")->assertRedirect();
        $this->actingAs($this->kasir)->post("/orders/{$order->id}/bill")->assertRedirect();

        $this->assertSame($before + 2, $order->printJobs()->where('type', 'receipt')->count());
    }

    public function test_bill_ditolak_tanpa_printer_kasir(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bill-no-printer',
            'type' => 'dine-in',
            'table_label' => '7',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::firstOrFail();

        Printer::where('station', 'cashier')->update(['is_active' => false]);

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/bill")
            ->assertSessionHasErrors('print');
    }

    public function test_printbridge_nonaktif_tidak_mengirim_payload(): void
    {
        config(['printing.bridge.enabled' => false]);

        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bridge-off',
            'type' => 'dine-in',
            'table_label' => '10',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertNull($response->json('printbridge'));
    }

    public function test_kasir_hanya_melihat_pesanan_selesai_miliknya(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-shared-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();
        $first = Order::firstOrFail();
        $this->actingAs($this->kasir)
            ->post("/orders/{$first->id}/pay", ['method' => 'cash', 'cash_received' => 50000])
            ->assertRedirect();

        $this->actingAs($this->kasirLain)->postJson('/pos/order', [
            'idempotency_key' => 'key-shared-2',
            'type' => 'takeaway',
            'queue_no' => '2',
            'customer_name' => 'Siti',
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 1]],
        ])->assertOk();
        $second = Order::orderByDesc('id')->firstOrFail();
        $this->actingAs($this->kasirLain)
            ->post("/orders/{$second->id}/pay", ['method' => 'qris'])
            ->assertRedirect();

        $this->actingAs($this->kasir)
            ->get('/orders/completed')
            ->assertOk()
            ->assertSee($first->order_no)
            ->assertDontSee('Siti')
            ->assertDontSee('Rp8.000')
            ->assertSee('Rp28.000');
    }

    public function test_reset_lalu_transaksi_baru_tetap_menambah_omset_tanpa_hitung_ganda(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reset-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $first = Order::firstOrFail();
        $firstNo = $first->order_no;

        $this->actingAs($this->superAdmin)->post(route('storage.run'))->assertRedirect();

        $this->assertDatabaseMissing('orders', ['id' => $first->id]);
        $this->assertDatabaseMissing('payments', ['order_id' => $first->id]);
        $this->assertSame(28000, (int) DailySummary::where('date', now()->toDateString())->first()->revenue);

        $this->actingAs($this->kasir)->get('/orders/completed')
            ->assertOk()
            ->assertDontSee($firstNo);

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('28.000');

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reset-2',
            'type' => 'takeaway',
            'queue_no' => '2',
            'customer_name' => 'Siti',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 1]],
        ])->assertOk();

        $second = Order::firstOrFail();
        $this->assertNotSame($firstNo, $second->order_no);

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('36.000');

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('36.000');

        $this->actingAs($this->kasir)->get('/orders/completed')
            ->assertOk()
            ->assertDontSee($firstNo)
            ->assertSee($second->order_no);
    }

    public function test_kasir_tidak_bisa_membuka_dashboard_dan_tidak_bisa_bayar_order_kasir_lain(): void
    {
        $this->actingAs($this->kasir)->get('/dashboard')->assertForbidden();

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-3',
            'type' => 'dine-in',
            'table_label' => '3',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $orderId = Order::first()->id;

        $this->actingAs($this->kasirLain)
            ->post("/orders/{$orderId}/pay", ['method' => 'cash', 'cash_received' => 100000])
            ->assertForbidden();
    }

    public function test_peringatan_shift_aktif_milik_orang_lain_dan_owner_spv_bisa_menutupnya(): void
    {
        $kasirBaru = User::create(['name' => 'Kasir D', 'username' => 'kasird', 'password' => 'password123', 'role' => 'kasir']);

        $this->actingAs($kasirBaru)->get('/pos')
            ->assertRedirect(route('shift.index'))
            ->assertSessionHas('shift_locked', true)
            ->assertSessionHasErrors('shift');

        $this->actingAs($kasirBaru)->get('/shift')
            ->assertOk()
            ->assertSee('Shift sedang dibuka oleh')
            ->assertSee('belum ditutup');

        $this->actingAs($kasirBaru)->post('/shift/open', ['opening_cash' => 100000])
            ->assertSessionHasErrors('shift');

        $ownerBaru = User::create(['name' => 'Owner B', 'username' => 'ownerb', 'password' => 'password123', 'role' => 'owner']);
        $this->actingAs($ownerBaru)->get('/pos')
            ->assertRedirect(route('shift.index'))
            ->assertSessionHasErrors('shift');
        $this->actingAs($ownerBaru)->get('/shift')
            ->assertOk()
            ->assertSee('Shift sedang dibuka oleh')
            ->assertSee('Tutup shift');

        $spv = User::create(['name' => 'SPV Shift', 'username' => 'spvshift', 'password' => 'password123', 'role' => 'spv']);
        $kasirShift = Shift::where('user_id', $this->kasir->id)->whereNull('closed_at')->firstOrFail();
        $ownerShift = Shift::where('user_id', $this->owner->id)->whereNull('closed_at')->firstOrFail();

        $this->actingAs($kasirBaru)->post(route('shift.close.other', $ownerShift), ['closing_cash' => 0])->assertForbidden();

        $this->actingAs($spv)->post(route('shift.close.other', $kasirShift), ['closing_cash' => 100000])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($kasirShift->fresh()->closed_at);
        $this->assertSame($spv->id, (int) $kasirShift->fresh()->closed_approved_by);

        // Masih ada shift lain terbuka, jadi belum bisa buka shift baru.
        $this->actingAs($spv)->post('/shift/open', ['opening_cash' => 50000])->assertSessionHasErrors('shift');

        foreach (Shift::whereNull('closed_at')->get() as $openShift) {
            $this->actingAs($this->owner)->post(route('shift.close.other', $openShift), ['closing_cash' => 100000])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($kasirBaru)->post('/shift/open', ['opening_cash' => 100000])
            ->assertSessionHasNoErrors();
        $this->actingAs($kasirBaru)->get('/pos')->assertOk();
    }

    public function test_order_ditolak_tanpa_shift_aktif(): void
    {
        $tanpaShift = User::create(['name' => 'Kasir C', 'username' => 'kasirc', 'password' => 'password123', 'role' => 'kasir']);

        $this->actingAs($tanpaShift)->postJson('/pos/order', [
            'idempotency_key' => 'key-test-4',
            'type' => 'dine-in',
            'table_label' => '4',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertStatus(422);
    }

    public function test_dine_in_tanpa_nomor_meja_diterima(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-no-label',
            'type' => 'dine-in',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['type' => 'dine-in', 'table_label' => null, 'customer_name' => 'Budi']);
    }

    public function test_nama_pelanggan_wajib_diisi(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-no-customer',
            'type' => 'dine-in',
            'table_label' => '1',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors('customer_name');
    }

    public function test_cetak_ulang_struk_transaksi_lunas_membuat_salinan(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reprint',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();
        $before = $order->printJobs()->where('type', 'receipt')->count();

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/reprint")
            ->assertRedirect();

        $this->assertSame($before + 1, $order->printJobs()->where('type', 'receipt')->count());
        $this->assertDatabaseHas('print_jobs', ['type' => 'receipt', 'is_reprint' => true, 'status' => 'pending']);
    }

    public function test_printbridge_mengirim_struk_kasir_dan_tiket_dapur(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.transport' => 'intent',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        // Mode dua stasiun hanya berlaku bila printer dapur adalah printer tablet (bluetooth).
        Printer::where('station', 'kitchen')->update(['is_cashier_bluetooth' => true]);

        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-printbridge',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $response->assertJsonPath('printbridge.url', 'http://127.0.0.1:40213');
        $response->assertJsonPath('printbridge.route', 'format');
        $response->assertJsonPath('printbridge.transport', 'intent');
        $response->assertJsonPath('printbridge.content_type', 'application/octet-stream');
        $response->assertJsonCount(2, 'printbridge.jobs');
        $response->assertJsonFragment(['station' => 'cashier', 'printer' => 'Kasir', 'format' => '58', 'transport' => 'intent']);
        $response->assertJsonFragment(['station' => 'kitchen', 'printer' => 'Dapur', 'format' => '58', 'transport' => 'http']);

        foreach ($response->json('printbridge.jobs') as $job) {
            $this->assertNotEmpty($job['payload']);
            $this->assertNotEmpty($job['uuid']);
        }
    }

    public function test_cetak_struk_open_bill_mengirim_payload_printbridge(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.transport' => 'intent',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bill-bridge',
            'type' => 'dine-in',
            'table_label' => '9',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/bill")
            ->assertRedirect()
            ->assertSessionHas('printbridge');

        $payload = session('printbridge');
        $this->assertSame('http://127.0.0.1:40213', $payload['url']);
        $this->assertSame('intent', $payload['transport']);

        $cashierJobs = array_values(array_filter($payload['jobs'], fn ($job) => $job['station'] === 'cashier'));
        $this->assertNotEmpty($cashierJobs);
        $this->assertSame('Kasir', $cashierJobs[0]['printer']);
        $this->assertNotEmpty($cashierJobs[0]['payload']);
    }

    public function test_cetak_ulang_dari_pesanan_selesai_mengirim_payload_printbridge(): void
    {
        config([
            'printing.bridge.enabled' => true,
            'printing.bridge.url' => 'http://127.0.0.1:40213',
            'printing.bridge.cashier_printer' => 'Kasir',
            'printing.bridge.kitchen_printer' => 'Dapur',
            'printing.bridge.raw_content_type' => 'application/octet-stream',
            'printing.bridge.route' => 'format',
            'printing.bridge.transport' => 'intent',
            'printing.bridge.cashier_package' => 'ru.a402d.rawbtprinter',
            'printing.bridge.kitchen_package' => 'hr.exebot.printbridge',
        ]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reprint-bridge',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/reprint")
            ->assertRedirect()
            ->assertSessionHas('printbridge');

        $payload = session('printbridge');
        $this->assertSame('http://127.0.0.1:40213', $payload['url']);

        $cashierJobs = array_values(array_filter($payload['jobs'], fn ($job) => $job['station'] === 'cashier'));
        $this->assertNotEmpty($cashierJobs);
        $this->assertNotEmpty($cashierJobs[0]['payload']);
    }

    public function test_nama_pelanggan_tersimpan_pada_order(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-customer',
            'type' => 'takeaway',
            'queue_no' => '7',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['customer_name' => 'Budi', 'queue_no' => '7']);
    }

    public function test_cetak_ulang_ditolak_untuk_order_batal(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-reprint-void',
            'type' => 'dine-in',
            'table_label' => '1',
            'customer_name' => 'Budi',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $order = Order::first();
        $order->update(['status' => 'void']);

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/reprint")
            ->assertSessionHasErrors('print');
    }
}
