<?php

namespace App\Services;

use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PrintWorker
{
    /** Batas percobaan sebelum status menjadi failed. */
    public const MAX_ATTEMPTS = 3;

    /** Backoff detik per percobaan (index = attempts setelah gagal). */
    public const BACKOFF = [5, 15, 45];

    /** Lama lease klaim job (detik). */
    public const LEASE_SECONDS = 60;

    public function __construct(private readonly PrinterTransport $transport) {}

    /**
     * Ambil dan proses job yang siap cetak. Mengembalikan ringkasan hasil.
     *
     * @return array{printed:int, failed:int, skipped:int}
     */
    public function run(string $agentName = 'worker', int $limit = 20): array
    {
        $summary = ['printed' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($this->claimDue($agentName, $limit) as $job) {
            $result = $this->process($job);
            $summary[$result]++;
        }

        return $summary;
    }

    /**
     * Klaim job pending yang sudah jatuh tempo secara atomik (hindari dobel ambil).
     *
     * @return Collection<int, PrintJob>
     */
    public function claimDue(string $agentName, int $limit = 20): Collection
    {
        if (config('printing.bridge.enabled') || ! config('printing.lan_from_server')) {
            return collect();
        }

        return DB::transaction(function () use ($agentName, $limit) {
            $due = PrintJob::query()
                ->where('status', 'pending')
                ->whereNotNull('payload')
                ->whereHas('printer', fn ($q) => $q->where('is_cashier_bluetooth', false))
                ->where(function ($q) {
                    $q->whereNull('next_attempt_at')
                        ->orWhere('next_attempt_at', '<=', now());
                })
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            foreach ($due as $job) {
                $job->update([
                    'status' => 'claimed',
                    'claimed_by' => $agentName,
                    'lease_expires_at' => now()->addSeconds(self::LEASE_SECONDS),
                ]);
            }

            return $due;
        });
    }

    /**
     * @return 'printed'|'failed'
     */
    public function process(PrintJob $job): string
    {
        $job->loadMissing('printer');

        try {
            if (! $job->printer) {
                throw new \RuntimeException('Printer tujuan tidak ditemukan.');
            }

            $this->transport->sendRaw($job->printer, (string) $job->payload);
        } catch (Throwable $e) {
            return $this->handleFailure($job, $e);
        }

        $job->update([
            'status' => 'printed',
            'printed_at' => now(),
            'attempts' => $job->attempts + 1,
            'lease_expires_at' => null,
            'last_error' => null,
        ]);

        return 'printed';
    }

    private function handleFailure(PrintJob $job, Throwable $e): string
    {
        $attempts = $job->attempts + 1;
        $error = mb_substr($e->getMessage(), 0, 255);
        $willRetry = $attempts < self::MAX_ATTEMPTS;

        $job->update([
            'status' => $willRetry ? 'pending' : 'failed',
            'attempts' => $attempts,
            'last_error' => $error,
            'claimed_by' => null,
            'lease_expires_at' => null,
            'next_attempt_at' => $willRetry
                ? now()->addSeconds(self::BACKOFF[$attempts - 1] ?? 45)
                : $job->next_attempt_at,
        ]);

        Log::warning('Print job gagal', [
            'job' => $job->uuid,
            'printer' => $job->printer?->name,
            'attempt' => $attempts,
            'retry' => $willRetry,
            'error' => $error,
        ]);

        return $willRetry ? 'skipped' : 'failed';
    }

    /**
     * Lepas lease job yang kedaluwarsa agar bisa diambil lagi.
     */
    public function releaseExpired(): int
    {
        return PrintJob::query()
            ->where('status', 'claimed')
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<=', now())
            ->update([
                'status' => 'pending',
                'claimed_by' => null,
                'lease_expires_at' => null,
            ]);
    }

    /**
     * Perbarui status online/offline printer (heartbeat).
     */
    public function heartbeat(): int
    {
        $updated = 0;

        Printer::query()->where('is_active', true)->each(function (Printer $printer) use (&$updated) {
            $online = $this->transport->probe($printer);

            $printer->update([
                'last_status' => $online ? 'online' : 'offline',
                'last_seen_at' => $online ? now() : $printer->last_seen_at,
            ]);

            $updated++;
        });

        return $updated;
    }

    /**
     * Cetak ulang paksa: reset job failed menjadi pending.
     */
    public function requeue(PrintJob $job): void
    {
        $job->update([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => now(),
            'claimed_by' => null,
            'lease_expires_at' => null,
            'last_error' => null,
        ]);
    }
}
