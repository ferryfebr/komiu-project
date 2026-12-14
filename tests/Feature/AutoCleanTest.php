<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shift;
use App\Models\User;
use App\Services\StorageGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutoCleanTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private Shift $shift;

    private MenuItem $menu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $this->shift = Shift::create([
            'user_id' => $this->kasir->id,
            'opening_cash' => 0,
            'opened_at' => now()->subDays(10),
        ]);

        $category = Category::create(['name' => 'Makanan']);
        $this->menu = MenuItem::create(['category_id' => $category->id, 'name' => 'Nasi Goreng', 'price' => 25000]);
    }

    public function test_log_aktivitas_dipangkas_sesuai_batas(): void
    {
        

        for ($i = 1; $i <= 8; $i++) {
            ActivityLog::create(['action' => 'test', 'description' => 'log '.$i]);
        }

        $removed = app(StorageGuard::class)->trimActivityLogs(5);

        $this->assertSame(3, $removed);
        $this->assertSame(5, ActivityLog::count());
        $this->assertDatabaseMissing('activity_logs', ['description' => 'log 1']);
        $this->assertDatabaseHas('activity_logs', ['description' => 'log 8']);
    }

    public function test_transaksi_lama_dipangkas_dan_ringkasan_tetap_ada(): void
    {
        $oldDate = now()->subDays(4);
        $newDate = now()->subDays(3);

        $old = $this->makePaidOrder('A-TEST-1', $oldDate, 25000);
        $new = $this->makePaidOrder('A-TEST-2', $newDate, 50000);

        app(StorageGuard::class)->archiveDailySummaries(30);

        

        $removed = app(StorageGuard::class)->trimOrders(1);

        $this->assertSame(1, $removed);
        $this->assertSame(1, Order::whereIn('status', ['paid', 'void'])->count());
        $this->assertDatabaseMissing('orders', ['id' => $old->id]);
        $this->assertDatabaseMissing('payments', ['order_id' => $old->id]);
        $this->assertDatabaseHas('orders', ['id' => $new->id]);

        $summary = DailySummary::where('date', $oldDate->toDateString())->first();
        $this->assertNotNull($summary);
        $this->assertTrue($summary->sealed);
        $this->assertSame(25000, $summary->revenue);
    }

    public function test_dashboard_all_time_tetap_menghitung_transaksi_yang_sudah_dipangkas(): void
    {
        $this->makePaidOrder('A-TEST-1', now()->subDays(4), 25000);
        $this->makePaidOrder('A-TEST-2', now()->subDays(3), 50000);

        app(StorageGuard::class)->archiveDailySummaries(30);
        
        app(StorageGuard::class)->trimOrders(1);

        $this->actingAs($this->owner)
            ->get(route('dashboard', ['range' => 'all']))
            ->assertOk()
            ->assertSee('75.000');
    }

    public function test_shift_lama_dipangkas_sesuai_batas(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            Shift::create([
                'user_id' => $this->kasir->id,
                'opening_cash' => 0,
                'opened_at' => now()->subDays($i + 1),
                'closed_at' => now()->subDays($i + 1)->addHours(8),
            ]);
        }

        $removed = app(StorageGuard::class)->trimShifts(1);

        $this->assertSame(2, $removed);
        $this->assertSame(1, Shift::whereNotNull('closed_at')->count());
    }

    public function test_payload_cetak_dikosongkan_setelah_printed(): void
    {
        $printer = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1']);

        $printed = PrintJob::create([
            'uuid' => 'job-1', 'printer_id' => $printer->id, 'type' => 'receipt',
            'payload' => 'data', 'status' => 'printed', 'dedupe_key' => 'd1',
        ]);
        $pending = PrintJob::create([
            'uuid' => 'job-2', 'printer_id' => $printer->id, 'type' => 'receipt',
            'payload' => 'data', 'status' => 'pending', 'dedupe_key' => 'd2',
        ]);

        $cleared = app(StorageGuard::class)->clearPrintedPayloads();

        $this->assertSame(1, $cleared);
        $this->assertNull($printed->fresh()->payload);
        $this->assertSame('data', $pending->fresh()->payload);
    }

    public function test_failed_jobs_dan_sesi_kedaluwarsa_dibersihkan(): void
    {
        foreach (range(1, 3) as $i) {
            DB::table('failed_jobs')->insert([
                'uuid' => 'f'.$i, 'connection' => 'database', 'queue' => 'default',
                'payload' => 'x', 'exception' => 'err', 'failed_at' => now(),
            ]);
        }

        $this->assertSame(2, app(StorageGuard::class)->trimFailedJobs(1));
        $this->assertSame(1, DB::table('failed_jobs')->count());

        DB::table('sessions')->insert([
            'id' => 'old', 'user_id' => null, 'ip_address' => null, 'user_agent' => null,
            'payload' => 'x', 'last_activity' => now()->subDays(2)->getTimestamp(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'new', 'user_id' => null, 'ip_address' => null, 'user_agent' => null,
            'payload' => 'x', 'last_activity' => now()->getTimestamp(),
        ]);

        $this->assertSame(1, app(StorageGuard::class)->trimExpiredSessions());
        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->assertDatabaseHas('sessions', ['id' => 'new']);
    }

    private function makePaidOrder(string $orderNo, \DateTimeInterface $paidAt, int $total): Order
    {
        $order = Order::create([
            'order_no' => $orderNo,
            'type' => 'dine-in',
            'status' => 'paid',
            'subtotal' => $total,
            'total' => $total,
            'cashier_id' => $this->kasir->id,
            'shift_id' => $this->shift->id,
            'idempotency_key' => $orderNo,
            'opened_at' => $paidAt,
            'paid_at' => $paidAt,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'menu_item_id' => $this->menu->id,
            'name_snapshot' => $this->menu->name,
            'unit_price' => $total,
            'qty' => 1,
            'batch_no' => 1,
            'status' => 'active',
        ]);

        Payment::create([
            'order_id' => $order->id,
            'method' => 'cash',
            'amount' => $total,
            'received_by' => $this->kasir->id,
            'paid_at' => $paidAt,
        ]);

        return $order;
    }
}