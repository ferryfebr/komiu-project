<?php

namespace App\Http\Controllers;

use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\PrintWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bridge untuk tablet kasir yang memakai aplikasi RawBT (Bluetooth) atau
 * printer kasir LAN. Tablet menarik job kasir lewat endpoint ini lalu
 * meneruskannya ke RawBT via intent, atau menandainya tercetak untuk LAN.
 */
class RawbtController extends Controller
{
    public function __construct(private readonly PrintWorker $worker) {}

    /**
     * Ambil job kasir yang masih pending untuk dicetak tablet.
     */
    public function pull(Request $request): JsonResponse
    {
        $printer = Printer::cashier();
        if (! $printer || ! $printer->is_cashier_bluetooth) {
            return response()->json(['printer' => null, 'jobs' => []]);
        }

        $this->worker->releaseExpired();

        $jobs = DB::transaction(function () use ($printer) {
            $jobs = PrintJob::query()
                ->where('printer_id', $printer->id)
                ->whereIn('type', ['receipt', 'test'])
                ->where('status', 'pending')
                ->whereNotNull('payload')
                ->where(function ($q) {
                    $q->whereNull('next_attempt_at')
                        ->orWhere('next_attempt_at', '<=', now());
                })
                ->orderBy('id')
                ->limit(1)
                ->lockForUpdate()
                ->get();

            foreach ($jobs as $job) {
                $job->update([
                    'status' => 'claimed',
                    'claimed_by' => 'rawbt',
                    'lease_expires_at' => now()->addSeconds(PrintWorker::LEASE_SECONDS),
                ]);
            }

            return $jobs;
        });

        return response()->json([
            'printer' => [
                'id' => $printer->id,
                'name' => $printer->name,
                'ip' => $printer->ip,
                'port' => $printer->port,
                'paper_width_mm' => $printer->paper_width_mm,
            ],
            'jobs' => $jobs->map(fn (PrintJob $job) => [
                'uuid' => $job->uuid,
                'type' => $job->type,
                'payload' => $job->payload,
                'rawbt_intent' => $this->rawbtIntent((string) $job->payload),
            ])->values(),
        ]);
    }

    /**
     * Konfirmasi hasil cetak dari tablet.
     */
    public function ack(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:printed,failed'],
            'error' => ['nullable', 'string', 'max:255'],
        ]);

        $job = PrintJob::where('uuid', $uuid)->firstOrFail();

        if ($data['status'] === 'printed') {
            $job->update([
                'status' => 'printed',
                'printed_at' => now(),
                'attempts' => $job->attempts + 1,
                'last_error' => null,
            ]);
        } else {
            $job->update([
                'status' => $job->attempts + 1 >= PrintWorker::MAX_ATTEMPTS ? 'failed' : 'pending',
                'attempts' => $job->attempts + 1,
                'last_error' => $data['error'] ?? 'Gagal cetak di tablet.',
                'next_attempt_at' => now()->addSeconds(5),
            ]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Bungkus payload ESC/POS menjadi RawBT intent URL (scheme rawbt).
     */
    private function rawbtIntent(string $payloadBase64): string
    {
        $package = config('printing.bridge.cashier_package', 'ru.a402d.rawbtprinter');

        return 'intent:base64,'.$payloadBase64
            .'#Intent;scheme=rawbt;package='.$package.';end;';
    }
}
