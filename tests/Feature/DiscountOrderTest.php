<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $spv;

    private User $kasir;

    private MenuItem $food;

    private MenuItem $drink;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11', 'paper_width_mm' => 58]);

        $foodCategory = Category::create(['name' => 'Makanan Berat', 'station' => 'kitchen']);
        $drinkCategory = Category::create(['name' => 'Minuman', 'station' => 'bar']);

        $this->food = MenuItem::create(['category_id' => $foodCategory->id, 'name' => 'Nasi Goreng', 'price' => 28000]);
        $this->drink = MenuItem::create(['category_id' => $drinkCategory->id, 'name' => 'Es Teh', 'price' => 8000]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->spv = User::create(['name' => 'SPV', 'username' => 'spv', 'password' => 'password123', 'role' => 'spv']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        foreach ([$this->owner, $this->spv, $this->kasir] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'idempotency_key' => 'disc-'.uniqid(),
            'type' => 'dine-in',
            'table_label' => '5',
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 2],
                ['menu_item_id' => $this->drink->id, 'qty' => 1],
            ],
        ], $overrides);
    }

    public function test_owner_memberi_diskon_persen_dan_total_serta_struk_benar(): void
    {
        $response = $this->actingAs($this->owner)->postJson('/pos/order', $this->basePayload([
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 60000,
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_reason' => 'Promo grand opening',
        ]))->assertOk();

        $response->assertJsonPath('total', 57600);
        $response->assertJsonPath('change', 2400);

        $order = Order::firstOrFail();
        $this->assertSame(64000, (int) $order->subtotal);
        $this->assertSame('percent', $order->discount_type);
        $this->assertSame(10, (int) $order->discount_value);
        $this->assertSame(6400, (int) $order->discount_amount);
        $this->assertSame('Promo grand opening', $order->discount_reason);
        $this->assertSame($this->owner->id, (int) $order->discount_by);
        $this->assertSame(57600, (int) $order->total);
        $this->assertSame($this->owner->id, (int) $order->discount_by);

        $payment = $order->payments()->firstOrFail();
        $this->assertSame(57600, (int) $payment->amount);
        $this->assertSame(2400, (int) $payment->change_amount);
        $this->assertSame(57600, (int) DailySummary::where('date', now()->toDateString())->firstOrFail()->revenue);

        $job = $order->printJobs()->where('type', 'receipt')->firstOrFail();
        $payload = base64_decode($job->payload);
        $this->assertStringContainsString('Diskon', $payload);
        $this->assertStringContainsString('Promo grand opening', $payload);
        $this->assertStringContainsString('6.400', $payload);
        $this->assertStringContainsString('57.600', $payload);
    }

    public function test_spv_bisa_memberi_diskon_nominal(): void
    {
        $this->actingAs($this->spv)->postJson('/pos/order', $this->basePayload([
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
            'discount_type' => 'nominal',
            'discount_value' => 5000,
            'discount_reason' => 'Pelanggan member',
        ]))->assertOk()->assertJsonPath('total', 23000);

        $order = Order::firstOrFail();
        $this->assertSame(5000, (int) $order->discount_amount);
        $this->assertSame(23000, (int) $order->total);
    }

    public function test_kasir_tidak_bisa_memberi_diskon(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', $this->basePayload([
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_reason' => 'Coba-coba',
        ]))->assertForbidden();

        $this->assertSame(0, Order::count());
    }

    public function test_diskon_wajib_keterangan_dan_persen_maksimal_100(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/order', $this->basePayload([
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_reason' => '',
        ]))->assertStatus(422)->assertJsonValidationErrors('discount_reason');

        $this->actingAs($this->owner)->postJson('/pos/order', $this->basePayload([
            'discount_type' => 'percent',
            'discount_value' => 150,
            'discount_reason' => 'Terlalu besar',
        ]))->assertStatus(422)->assertJsonValidationErrors('discount_value');
    }

    public function test_edit_open_bill_menghitung_ulang_diskon(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/order', $this->basePayload([
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 2]],
            'discount_type' => 'nominal',
            'discount_value' => 5000,
            'discount_reason' => 'Voucher',
        ]))->assertOk()->assertJsonPath('total', 51000);

        $order = Order::firstOrFail();
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->owner)->putJson("/pos/order/{$order->id}", [
            'items' => [['id' => $item->id, 'menu_item_id' => $this->food->id, 'qty' => 1]],
            'discount_type' => 'percent',
            'discount_value' => 25,
            'discount_reason' => 'Ubah diskon',
        ])->assertOk()->assertJsonPath('total', 21000);

        $order->refresh();
        $this->assertSame(28000, (int) $order->subtotal);
        $this->assertSame(7000, (int) $order->discount_amount);
        $this->assertSame(21000, (int) $order->total);
    }

    public function test_diskon_nominal_tidak_melebihi_subtotal(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/order', $this->basePayload([
            'items' => [['menu_item_id' => $this->drink->id, 'qty' => 1]],
            'discount_type' => 'nominal',
            'discount_value' => 20000,
            'discount_reason' => 'Voucher besar',
        ]))->assertOk()->assertJsonPath('total', 0);

        $this->assertSame(8000, (int) Order::firstOrFail()->discount_amount);
    }

    public function test_metode_debit_diterima_dan_card_ditolak(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', $this->basePayload([
            'type' => 'takeaway',
            'table_label' => null,
            'queue_no' => '1',
            'pay' => true,
            'method' => 'debit',
        ]))->assertOk();

        $this->assertDatabaseHas('payments', ['method' => 'debit', 'amount' => 64000]);
        $this->assertContains('debit', Payment::METHODS);
        $this->assertArrayNotHasKey('card', Payment::methodOptions());

        $this->actingAs($this->kasir)->postJson('/pos/order', $this->basePayload([
            'type' => 'takeaway',
            'table_label' => null,
            'queue_no' => '2',
            'pay' => true,
            'method' => 'card',
        ]))->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_satu_keranjang_bisa_campuran_dine_in_dan_take_away(): void
    {
        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'mix-'.uniqid(),
            'type' => 'dine-in',
            'table_label' => '12',
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 1, 'service_type' => 'dine-in'],
                ['menu_item_id' => $this->drink->id, 'qty' => 1, 'service_type' => 'takeaway'],
            ],
        ])->assertOk();

        $response->assertJsonPath('total', 36000);
        $order = Order::firstOrFail();
        $items = $order->items()->orderBy('id')->get();

        $this->assertSame('dine-in', $items[0]->service_type);
        $this->assertSame('takeaway', $items[1]->service_type);

        $ticketJobs = $order->printJobs()->where('type', 'kitchen')->with('printer')->get();
        $kitchenJob = $ticketJobs->first(fn ($job) => $job->printer?->station === 'kitchen');
        $barJob = $ticketJobs->first(fn ($job) => $job->printer?->station === 'cashier');

        $this->assertNotNull($kitchenJob);
        $this->assertNotNull($barJob);
        $this->assertCount(2, $ticketJobs);

        $kitchenPlain = preg_replace('/\x1B\x45[\x00\x01]/', '', base64_decode($kitchenJob->payload));
        $kitchenPlain = preg_replace('/\s+/', ' ', $kitchenPlain);
        $this->assertStringContainsString('DAPUR', $kitchenPlain);
        $this->assertStringContainsString('NASI GORENG', $kitchenPlain);
        $this->assertStringContainsString('DINE-IN', $kitchenPlain);
        $this->assertStringNotContainsString('ES TEH', $kitchenPlain);

        $barPlain = preg_replace('/\x1B\x45[\x00\x01]/', '', base64_decode($barJob->payload));
        $barPlain = preg_replace('/\s+/', ' ', $barPlain);
        $this->assertStringContainsString('BAR', $barPlain);
        $this->assertStringContainsString('ES TEH', $barPlain);
        $this->assertStringContainsString('TAKEAWAY', $barPlain);
        $this->assertStringNotContainsString('NASI GORENG', $barPlain);

        $this->assertSame('dine-in', $response->json('order.lines.0.service_type'));
        $this->assertSame('takeaway', $response->json('order.lines.1.service_type'));

        $this->actingAs($this->kasir)
            ->post("/orders/{$order->id}/pay", ['method' => 'cash', 'cash_received' => 50000])
            ->assertRedirect();

        $order->refresh();
        $receipt = $order->printJobs()->where('type', 'receipt')->firstOrFail();
        $receiptPlain = base64_decode($receipt->payload);
        $this->assertStringContainsString('[DINE IN]', $receiptPlain);
        $this->assertStringContainsString('[TAKE AWAY]', $receiptPlain);
    }

    public function test_campuran_tanpa_nomor_meja_tetap_diterima(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'mix-no-table-'.uniqid(),
            'type' => 'takeaway',
            'queue_no' => '7',
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 1, 'service_type' => 'dine-in'],
                ['menu_item_id' => $this->drink->id, 'qty' => 1, 'service_type' => 'takeaway'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['type' => 'takeaway', 'table_label' => null, 'queue_no' => '7']);
        $this->assertSame(1, Order::count());
    }
}
