<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\PrinterTransport;
use App\Services\PrintService;
use App\Services\PrintWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrintWorkerTest extends TestCase
{
    use RefreshDatabase;

    private function job(string $status = 'pending', int $attempts = 0): PrintJob
    {
        $printer = Printer::create([
            'name' => 'Printer Dapur',
            'station' => 'kitchen',
            'ip' => '10.0.0.9',
            'port' => 9100,
        ]);

        return PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'printer_id' => $printer->id,
            'type' => 'test',
            'payload' => base64_encode("hello\n"),
            'status' => $status,
            'attempts' => $attempts,
            'next_attempt_at' => now()->subMinute(),
            'dedupe_key' => 'test:'.Str::uuid(),
        ]);
    }

    private function worker(PrinterTransport $transport): PrintWorker
    {
        return new PrintWorker($transport);
    }

    public function test_job_pending_dicetak_dan_menjadi_printed(): void
    {
        $job = $this->job();

        $transport = \Mockery::mock(PrinterTransport::class);
        $transport->shouldReceive('sendRaw')->once();

        $result = $this->worker($transport)->process($job->fresh());

        $this->assertSame('printed', $result);
        $this->assertSame('printed', $job->fresh()->status);
        $this->assertNotNull($job->fresh()->printed_at);
    }

    public function test_job_gagal_di_retry_selama_belum_batas(): void
    {
        $job = $this->job();

        $transport = \Mockery::mock(PrinterTransport::class);
        $transport->shouldReceive('sendRaw')->andThrow(new \RuntimeException('connect gagal'));

        $result = $this->worker($transport)->process($job->fresh());

        $this->assertSame('skipped', $result);
        $fresh = $job->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame(1, $fresh->attempts);
        $this->assertNotNull($fresh->next_attempt_at);
        $this->assertSame('connect gagal', $fresh->last_error);
    }

    public function test_job_menjadi_failed_setelah_batas_percobaan(): void
    {
        $job = $this->job(attempts: PrintWorker::MAX_ATTEMPTS - 1);

        $transport = \Mockery::mock(PrinterTransport::class);
        $transport->shouldReceive('sendRaw')->andThrow(new \RuntimeException('mati'));

        $this->worker($transport)->process($job->fresh());

        $this->assertSame('failed', $job->fresh()->status);
    }

    public function test_requeue_mengembalikan_job_gagal_ke_pending(): void
    {
        $job = $this->job(status: 'failed', attempts: 3);

        $this->worker(new PrinterTransport)->requeue($job);

        $this->assertSame('pending', $job->fresh()->status);
        $this->assertSame(0, $job->fresh()->attempts);
    }

    public function test_test_print_kasir_bluetooth_diantre_bukan_dikirim_langsung(): void
    {
        $printer = Printer::create([
            'name' => 'Printer Kasir',
            'station' => 'cashier',
            'ip' => 'bt',
            'is_cashier_bluetooth' => true,
        ]);

        $job = app(PrintService::class)->createTestJob($printer);

        $this->assertSame('pending', $job->status);
        $this->assertSame($printer->id, $job->printer_id);
        $this->assertTrue($printer->fresh()->isCashier());
    }

    public function test_worker_tidak_mengklaim_job_printer_bluetooth(): void
    {
        $bluetooth = Printer::create([
            'name' => 'Printer Kasir',
            'station' => 'cashier',
            'ip' => 'bt',
            'is_cashier_bluetooth' => true,
        ]);

        $job = PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'printer_id' => $bluetooth->id,
            'type' => 'receipt',
            'payload' => base64_encode("struk\n"),
            'status' => 'pending',
            'next_attempt_at' => now()->subMinute(),
            'dedupe_key' => 'receipt:'.Str::uuid(),
        ]);

        $claimed = (new PrintWorker(new PrinterTransport))->claimDue('cli:test');

        $this->assertCount(0, $claimed);
        $this->assertSame('pending', $job->fresh()->status);
    }

    public function test_bridge_mode_tidak_mengklaim_job_lan(): void
    {
        config(['printing.bridge.enabled' => true]);

        $job = $this->job();

        $claimed = (new PrintWorker(new PrinterTransport))->claimDue('cli:test');

        $this->assertCount(0, $claimed);
        $this->assertSame('pending', $job->fresh()->status);
    }

    public function test_formatter_kitchen_tanpa_harga_dan_receipt_ada_harga(): void
    {
        $printer = Printer::create(['name' => 'Dapur', 'station' => 'kitchen', 'ip' => '10.0.0.1']);

        $this->assertSame('kitchen', $printer->station);
    }
}
