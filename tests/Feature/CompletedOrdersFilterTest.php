<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompletedOrdersFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private MenuItem $food;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);

        $category = Category::create(['name' => 'Makanan']);
        $this->food = MenuItem::create(['category_id' => $category->id, 'name' => 'Nasi Goreng', 'price' => 28000]);

        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);
    }

    private function pay(string $method, int $qty): string
    {
        return $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'filter-'.$method.'-'.uniqid(),
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Siti',
            'pay' => true,
            'method' => $method,
            'cash_received' => $method === 'cash' ? 100000 : null,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => $qty]],
        ])->assertOk()->json('order_no');
    }

    public function test_rekap_menampilkan_nominal_per_metode(): void
    {
        $this->pay('cash', 2);
        $this->pay('qris', 1);

        $this->actingAs($this->kasir)
            ->get(route('orders.completed'))
            ->assertOk()
            ->assertSee('Rekap nominal per metode bayar')
            ->assertSee('Tunai')
            ->assertSee('QRIS')
            ->assertSee('Rp56.000')
            ->assertSee('Rp28.000');
    }

    public function test_filter_metode_menyaring_daftar_dan_rekap(): void
    {
        $cashNo = $this->pay('cash', 2);
        $qrisNo = $this->pay('qris', 1);

        $this->actingAs($this->kasir)
            ->get(route('orders.completed', ['method' => 'qris']))
            ->assertOk()
            ->assertSee($qrisNo)
            ->assertDontSee($cashNo)
            ->assertDontSee('Rp56.000');
    }

    public function test_export_mengikuti_filter_metode(): void
    {
        $this->pay('cash', 2);
        $this->pay('qris', 1);

        $response = $this->actingAs($this->kasir)->get(route('orders.export', ['method' => 'qris']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_tanggal_tidak_valid_tidak_menyebabkan_error(): void
    {
        $this->actingAs($this->kasir)
            ->get(route('orders.completed', ['from' => 'bukan-tanggal', 'to' => 'juga-salah']))
            ->assertOk();
    }
}
