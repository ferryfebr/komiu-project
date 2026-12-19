<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintingStationTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private MenuItem $food;

    private MenuItem $drink;

    protected function setUp(): void
    {
        parent::setUp();

        $this->food = MenuItem::create([
            'category_id' => Category::create(['name' => 'Makanan Berat', 'station' => 'kitchen'])->id,
            'name' => 'Nasi Goreng', 'price' => 28000,
        ]);
        $this->drink = MenuItem::create([
            'category_id' => Category::create(['name' => 'Minuman', 'station' => 'bar'])->id,
            'name' => 'Kopi Susu', 'price' => 18000,
        ]);

        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);
    }

    public function test_tiket_bar_dan_struk_kasir_ke_printer_kasir_tiket_kitchen_ke_printer_kitchen(): void
    {
        $cashier = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => 'bt', 'paper_width_mm' => 58, 'chars_per_line' => 32, 'is_cashier_bluetooth' => true]);
        $kitchen = Printer::create(['name' => 'Dapur', 'station' => 'kitchen', 'ip' => '10.0.0.2', 'paper_width_mm' => 58, 'chars_per_line' => 32, 'is_cashier_bluetooth' => true]);

        config(['printing.bridge.enabled' => true]);

        $response = $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'print-station-'.uniqid(),
            'type' => 'dine-in',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [
                ['menu_item_id' => $this->food->id, 'qty' => 1],
                ['menu_item_id' => $this->drink->id, 'qty' => 1],
            ],
        ])->assertOk();

        $ticketJobs = PrintJob::whereIn('type', ['kitchen'])->with('printer')->get();
        $kitchenJob = $ticketJobs->first(fn ($job) => $job->printer_id === $kitchen->id);
        $barJob = $ticketJobs->first(fn ($job) => $job->printer_id === $cashier->id);

        $this->assertNotNull($kitchenJob);
        $this->assertNotNull($barJob);

        $kitchenPayload = base64_decode($kitchenJob->payload);
        $barPayload = base64_decode($barJob->payload);

        $this->assertStringContainsString('DAPUR', $kitchenPayload);
        $this->assertStringContainsString('NASI GORENG', $kitchenPayload);
        $this->assertStringNotContainsString('KOPI SUSU', $kitchenPayload);

        $this->assertStringContainsString('BAR', $barPayload);
        $this->assertStringContainsString('KOPI SUSU', $barPayload);
        $this->assertStringNotContainsString('NASI GORENG', $barPayload);

        $receiptJob = PrintJob::where('type', 'receipt')->firstOrFail();
        $this->assertSame($cashier->id, (int) $receiptJob->printer_id);

        $this->assertSame(58, $cashier->paper_width_mm);
        $this->assertSame(58, $kitchen->paper_width_mm);
        $this->assertSame('58', config('printing.bridge.cashier_format'));
        $this->assertSame('58', config('printing.bridge.kitchen_format'));

        $jobs = $response->json('printbridge.jobs');
        $this->assertNotNull($jobs);
        $this->assertCount(3, $jobs);

        $this->assertSame('kitchen', $jobs[0]['station']);
        $this->assertSame('Dapur', $jobs[0]['printer']);
        $this->assertSame('http', $jobs[0]['transport']);
        $this->assertSame('58', $jobs[0]['format']);

        $barBridgeJob = collect($jobs)->first(fn ($job) => $job['type'] === 'kitchen' && $job['station'] === 'cashier');
        $this->assertNotNull($barBridgeJob);
        $this->assertSame('Kasir', $barBridgeJob['printer']);
        $this->assertSame('intent', $barBridgeJob['transport']);
        $this->assertSame('58', $barBridgeJob['format']);

        // Struk kasir selalu job paling akhir.
        $this->assertSame('receipt', $jobs[2]['type']);
        $this->assertSame('cashier', $jobs[2]['station']);
        $this->assertSame('Kasir', $jobs[2]['printer']);
    }

    public function test_tanpa_printer_kitchen_tiket_kitchen_fallback_ke_printer_kasir(): void
    {
        $cashier = Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => 'bt', 'paper_width_mm' => 58, 'is_cashier_bluetooth' => true]);

        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'print-fallback-'.uniqid(),
            'type' => 'dine-in',
            'customer_name' => 'Siti',
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $job = PrintJob::where('type', 'kitchen')->firstOrFail();
        $this->assertSame($cashier->id, (int) $job->printer_id);
        $this->assertStringContainsString('DAPUR', base64_decode($job->payload));
    }
}
