<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shift;
use App\Models\User;
use App\Services\PrintFormatter;
use App\Services\PrintWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RawbtBridgeTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private Printer $cashier;

    private MenuItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = Printer::create([
            'name' => 'Printer Kasir',
            'station' => 'cashier',
            'ip' => 'bt',
            'is_cashier_bluetooth' => true,
        ]);
        Printer::create(['name' => 'Printer Dapur', 'station' => 'kitchen', 'ip' => '192.168.1.11']);

        $category = Category::create(['name' => 'Makanan']);
        $this->item = MenuItem::create(['category_id' => $category->id, 'name' => 'Nasi Goreng', 'price' => 28000]);

        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);
    }

    public function test_simpan_open_bill_mengantre_tiket_dapur(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-bill-1',
            'type' => 'dine-in',
            'table_label' => '1',
            'customer_name' => 'Budi',
            'print_receipt' => true,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('status', 'open');

        $this->assertDatabaseHas('print_jobs', [
            'type' => 'kitchen',
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('print_jobs', ['type' => 'receipt']);
    }

    public function test_submit_ulang_tidak_menggandakan_job_tiket_dapur(): void
    {
        $payload = [
            'idempotency_key' => 'key-bill-2',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'print_receipt' => true,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ];

        $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();
        $this->actingAs($this->kasir)->postJson('/pos/order', $payload)->assertOk();

        $this->assertSame(1, PrintJob::where('type', 'kitchen')->count());
    }

    public function test_pull_mengklaim_job_dan_ack_menandai_tercetak(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'key-pull-1',
            'type' => 'dine-in',
            'table_label' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->item->id, 'qty' => 1]],
        ])->assertOk();

        $job = PrintJob::where('type', 'receipt')->firstOrFail();

        $response = $this->actingAs($this->kasir)
            ->getJson('/print/rawbt/pull')
            ->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.uuid', $job->uuid);

        $this->assertStringStartsWith('intent:base64,', $response->json('jobs.0.rawbt_intent'));
        $this->assertSame('claimed', $job->fresh()->status);

        $this->actingAs($this->kasir)
            ->postJson("/print/rawbt/{$job->uuid}/ack", ['status' => 'printed'])
            ->assertOk();

        $this->assertSame('printed', $job->fresh()->status);
        $this->assertNotNull($job->fresh()->printed_at);
    }

    public function test_pull_memakai_package_rawbt_dari_konfigurasi(): void
    {
        config(['printing.bridge.cashier_package' => 'com.custom.rawbt']);

        PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => null,
            'printer_id' => $this->cashier->id,
            'type' => 'test',
            'batch_no' => 1,
            'payload' => PrintFormatter::for($this->cashier)->test(),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => 'test-config-'.Str::uuid(),
        ]);

        $response = $this->actingAs($this->kasir)
            ->getJson('/print/rawbt/pull')
            ->assertOk()
            ->assertJsonCount(1, 'jobs');

        $this->assertStringContainsString(
            '#Intent;scheme=rawbt;package=com.custom.rawbt;end;',
            $response->json('jobs.0.rawbt_intent'),
        );
    }

    public function test_ack_gagal_menaikkan_attempt_dan_kembali_pending(): void
    {
        $job = PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => null,
            'printer_id' => $this->cashier->id,
            'type' => 'test',
            'batch_no' => 1,
            'payload' => PrintFormatter::for($this->cashier)->test(),
            'status' => 'claimed',
            'attempts' => 0,
            'next_attempt_at' => now(),
            'dedupe_key' => 'ack-fail-'.Str::uuid(),
        ]);

        $this->actingAs($this->kasir)
            ->postJson("/print/rawbt/{$job->uuid}/ack", ['status' => 'failed', 'error' => 'kertas habis'])
            ->assertOk();

        $job->refresh();

        $this->assertSame('pending', $job->status);
        $this->assertSame(1, $job->attempts);
        $this->assertSame('kertas habis', $job->last_error);
    }

    public function test_ack_gagal_berulang_menjadi_failed(): void
    {
        $job = PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => null,
            'printer_id' => $this->cashier->id,
            'type' => 'test',
            'batch_no' => 1,
            'payload' => PrintFormatter::for($this->cashier)->test(),
            'status' => 'claimed',
            'attempts' => PrintWorker::MAX_ATTEMPTS - 1,
            'next_attempt_at' => now(),
            'dedupe_key' => 'ack-failed-'.Str::uuid(),
        ]);

        $this->actingAs($this->kasir)
            ->postJson("/print/rawbt/{$job->uuid}/ack", ['status' => 'failed'])
            ->assertOk();

        $this->assertSame('failed', $job->fresh()->status);
    }

    public function test_pull_kosong_untuk_printer_kasir_lan(): void
    {
        $this->cashier->update(['is_cashier_bluetooth' => false]);

        $this->actingAs($this->kasir)
            ->getJson('/print/rawbt/pull')
            ->assertOk()
            ->assertJsonCount(0, 'jobs');
    }
}
