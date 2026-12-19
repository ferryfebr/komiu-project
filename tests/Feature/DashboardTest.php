<?php

namespace Tests\Feature;

use App\Models\DailySummary;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        DailySummary::create([
            'date' => now()->subDays(1)->toDateString(),
            'revenue' => 125000,
            'orders_count' => 4,
            'items_sold' => 6,
            'void_count' => 0,
            'category_data' => [
                ['id' => 1, 'name' => 'Makanan', 'qty' => 5, 'revenue' => 100000],
                ['id' => 2, 'name' => 'Snack', 'qty' => 1, 'revenue' => 25000],
            ],
            'sealed' => true,
        ]);
    }

    public function test_owner_melihat_dashboard_all_time(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'all']))
            ->assertOk()
            ->assertSee('125.000')
            ->assertSee('Makanan')
            ->assertSee('Snack');
    }

    public function test_filter_harian_dan_bulanan_tidak_error(): void
    {
        foreach (['today', '7d', '1m', 'all'] as $range) {
            $this->actingAs($this->owner)
                ->get(route('dashboard', ['range' => $range]))
                ->assertOk();
        }
    }

    public function test_custom_range_terbalik_dinormalkan(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard', [
                'from' => now()->toDateString(),
                'to' => now()->subDays(5)->toDateString(),
            ]))
            ->assertOk();
    }

    public function test_transaksi_kasir_baru_langsung_mengubah_omset_dashboard_hari_ini(): void
    {
        $kasirBaru = User::create(['name' => 'Kasir Baru', 'username' => 'kasirbaru', 'password' => 'password123', 'role' => 'kasir']);
        $shift = Shift::create(['user_id' => $kasirBaru->id, 'opening_cash' => 0, 'opened_at' => now()]);

        Order::create([
            'order_no' => 'A-NEW-CASHIER-1', 'type' => 'dine-in', 'status' => 'paid',
            'subtotal' => 45000, 'total' => 45000,
            'cashier_id' => $kasirBaru->id, 'shift_id' => $shift->id,
            'idempotency_key' => 'new-cashier-1', 'opened_at' => now(), 'paid_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'today']))
            ->assertOk()
            ->assertSee('45.000');
    }

    public function test_ringkasan_hari_ini_yang_sudah_sealed_tetap_dihitung_ulang(): void
    {
        DailySummary::create([
            'date' => now()->toDateString(),
            'revenue' => 10000,
            'orders_count' => 1,
            'items_sold' => 1,
            'void_count' => 0,
            'category_data' => [],
            'sealed' => true,
        ]);

        $kasirBaru = User::create(['name' => 'Kasir Baru', 'username' => 'kasirbaru2', 'password' => 'password123', 'role' => 'kasir']);
        $shift = Shift::create(['user_id' => $kasirBaru->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $order = Order::create([
            'order_no' => 'A-NEW-CASHIER-2', 'type' => 'dine-in', 'status' => 'paid',
            'subtotal' => 45000, 'total' => 45000,
            'cashier_id' => $kasirBaru->id, 'shift_id' => $shift->id,
            'idempotency_key' => 'new-cashier-2', 'opened_at' => now(), 'paid_at' => now(),
        ]);
        DailySummary::addPaidOrder($order);

        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'today']))
            ->assertOk()
            ->assertSee('55.000');

        // Muat ulang dashboard tidak boleh menghitung ganda.
        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'today']))
            ->assertOk()
            ->assertSee('55.000');

        $this->assertTrue((bool) DailySummary::where('date', now()->toDateString())->first()->sealed);
    }

    public function test_dashboard_menampilkan_pemasukan_per_metode_pembayaran(): void
    {
        $kasir = User::create(['name' => 'Kasir Metode', 'username' => 'kasirmetode', 'password' => 'password123', 'role' => 'kasir']);
        $shift = Shift::create(['user_id' => $kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $methods = ['cash' => 30000, 'qris' => 20000, 'transfer' => 15000, 'debit' => 10000];
        foreach ($methods as $method => $amount) {
            $order = Order::create([
                'order_no' => 'A-METHOD-'.$method,
                'type' => 'takeaway',
                'status' => 'paid',
                'subtotal' => $amount,
                'total' => $amount,
                'cashier_id' => $kasir->id,
                'shift_id' => $shift->id,
                'idempotency_key' => 'method-'.$method,
                'opened_at' => now(),
                'paid_at' => now(),
            ]);

            Payment::create([
                'order_id' => $order->id,
                'method' => $method,
                'amount' => $amount,
                'received_by' => $kasir->id,
                'paid_at' => now(),
            ]);
        }

        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'today']))
            ->assertOk()
            ->assertSee('Pemasukan per metode pembayaran')
            ->assertSee('Tunai')
            ->assertSee('QRIS')
            ->assertSee('Transfer')
            ->assertSee('Debit')
            ->assertSee('Rp30.000')
            ->assertSee('Rp20.000')
            ->assertSee('Rp15.000')
            ->assertSee('Rp10.000');
    }

    public function test_kasir_tidak_bisa_melihat_dashboard_rentang_tanggal_dan_all_time(): void
    {
        $this->actingAs($this->kasir)
            ->get(route('dashboard', ['range' => 'all']))
            ->assertForbidden();

        $this->actingAs($this->kasir)
            ->get(route('dashboard', [
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertForbidden();
    }
}
