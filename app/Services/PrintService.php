<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Str;

/**
 * Cetak hanya dua stasiun: KASIR (struk) dan DAPUR (tiket dapur).
 * Semua item dapur menuju printer dapur; struk selalu ke printer kasir.
 */
class PrintService
{
    public function __construct(private readonly PrintWorker $worker) {}

    /**
     * Printer tujuan tiket dapur.
     *
     * Di mode bridge (tablet), printer dapur harus berupa printer tablet (bluetooth).
     * Bila printer dapur yang aktif justru printer LAN (tidak dipakai di mode ini),
     * tiket dapur memakai printer kasir agar kedua struk memakai konfigurasi yang sama.
     */
    private function kitchenPrinter(): ?Printer
    {
        $kitchen = Printer::kitchen();

        if (! $kitchen) {
            return Printer::cashier();
        }

        if (config('printing.bridge.enabled') && ! $kitchen->is_cashier_bluetooth) {
            return Printer::cashier() ?? $kitchen;
        }

        return $kitchen;
    }

    public function createKitchenJobs(Order $order, int $batchNo = 1, string $type = 'kitchen'): ?PrintJob
    {
        $printer = $this->kitchenPrinter();
        if (! $printer) {
            return null;
        }

        $order->loadMissing(['items.menuItem.category', 'items.modifiers.option', 'cashier']);

        $items = $order->items
            ->where('status', 'active')
            ->where('batch_no', $batchNo);

        if ($items->isEmpty()) {
            return null;
        }

        $job = PrintJob::firstOrCreate(
            ['dedupe_key' => "order:{$order->id}:batch:{$batchNo}:printer:{$printer->id}:{$type}"],
            [
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printer->id,
                'type' => $type,
                'batch_no' => $batchNo,
                'payload' => PrintFormatter::for($printer)->kitchen($order, $items, $type),
                'status' => 'pending',
                'next_attempt_at' => now(),
            ]
        );

        $this->dispatchLan($job);

        return $job;
    }

    public function createKitchenJobForItems(Order $order, iterable $items, string $type = 'kitchen_add', ?int $batchNo = null): ?PrintJob
    {
        $printer = $this->kitchenPrinter();
        if (! $printer) {
            return null;
        }

        $items = collect($items)->filter()->values();
        if ($items->isEmpty()) {
            return null;
        }

        $order->loadMissing('cashier');
        $batchNo ??= max(1, (int) $order->items()->max('batch_no'));

        $job = PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'printer_id' => $printer->id,
            'type' => $type,
            'batch_no' => $batchNo,
            'payload' => PrintFormatter::for($printer)->kitchen($order, $items, $type),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => "order:{$order->id}:batch:{$batchNo}:printer:{$printer->id}:{$type}:".Str::uuid(),
        ]);

        $this->dispatchLan($job);

        return $job;
    }

    public function createReceiptJob(Order $order, ?Printer $printer = null, bool $copy = false, string $kind = 'receipt'): ?PrintJob
    {
        $printer ??= Printer::cashier();
        if (! $printer) {
            return null;
        }

        $order->loadMissing(['items.modifiers.option', 'payments', 'cashier']);
        $payload = PrintFormatter::for($printer)->receipt($order, $order->items, $order->payments, $copy);
        $suffix = $copy ? ':copy:'.Str::uuid() : ':'.$kind;
        if ($kind === 'bill') {
            $suffix .= ':'.Str::uuid();
        }
        $dedupeKey = "order:{$order->id}{$suffix}";

        $job = PrintJob::firstOrCreate(
            ['dedupe_key' => $dedupeKey],
            [
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printer->id,
                'type' => 'receipt',
                'batch_no' => 1,
                'payload' => $payload,
                'status' => 'pending',
                'next_attempt_at' => now(),
                'is_reprint' => $copy,
            ]
        );

        $this->dispatchLan($job);

        return $job;
    }

    public function createVoidJobs(Order $order): void
    {
        $printer = $this->kitchenPrinter();
        if (! $printer) {
            return;
        }

        $order->loadMissing(['items.menuItem.category', 'items.modifiers.option', 'cashier']);

        $items = $order->items->where('status', 'active');
        if ($items->isEmpty()) {
            return;
        }

        $job = PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'printer_id' => $printer->id,
            'type' => 'void',
            'batch_no' => (int) $order->items->max('batch_no'),
            'payload' => PrintFormatter::for($printer)->kitchen($order, $items, 'void'),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => "order:{$order->id}:void:printer:{$printer->id}:".Str::uuid(),
        ]);

        $this->dispatchLan($job);
    }

    /**
     * Printer LAN dicetak server setelah response; job Bluetooth menunggu tarikan RawBT.
     */
    private function dispatchLan(PrintJob $job): void
    {
        if (! $job->wasRecentlyCreated || app()->runningUnitTests()) {
            return;
        }

        if (config('printing.bridge.enabled') || ! config('printing.lan_from_server')) {
            return;
        }

        $job->loadMissing('printer');
        if (! $job->printer || $job->printer->is_cashier_bluetooth) {
            return;
        }

        app()->terminating(function () use ($job) {
            $fresh = PrintJob::find($job->id);
            if ($fresh && $fresh->status === 'pending') {
                $this->worker->process($fresh);
            }
        });
    }

    /**
     * Payload job pending untuk PrintBridge Android (kasir Bluetooth + dapur LAN).
     *
     * Jika $sinceJobId diisi, hanya job dengan id > $sinceJobId yang dikirim
     * (job baru pada aksi ini) sehingga tiket lama tidak ikut tercetak ulang.
     *
     * @param  array<int, string>|null  $onlyTypes
     * @return array{url:string,content_type:string,ack_base:string,jobs:array<int,array<string,mixed>>}|null
     */
    public function bridgePayload(Order $order, ?array $onlyTypes = null, ?int $sinceJobId = null): ?array
    {
        if (! config('printing.bridge.enabled')) {
            return null;
        }

        $config = config('printing.bridge');

        $jobs = PrintJob::query()
            ->with('printer')
            ->where('order_id', $order->id)
            ->where('status', 'pending')
            ->whereNotNull('payload')
            ->when($sinceJobId !== null, fn ($q) => $q->where('id', '>', $sinceJobId))
            ->when($onlyTypes !== null, fn ($q) => $q->whereIn('type', $onlyTypes))
            ->orderBy('id')
            ->get()
            ->map(function (PrintJob $job) use ($config) {
                $station = $job->printer?->station;
                $isCashier = $station
                    ? $station === 'cashier'
                    : in_array($job->type, ['receipt', 'test'], true);

                $transport = $isCashier
                    ? ($config['cashier_transport'] ?? 'intent')
                    : ($config['kitchen_transport'] ?? 'http');

                return [
                    'uuid' => $job->uuid,
                    'type' => $job->type,
                    'station' => $isCashier ? 'cashier' : 'kitchen',
                    'transport' => $transport,
                    'printer' => $isCashier ? $config['cashier_printer'] : $config['kitchen_printer'],
                    'package' => $isCashier ? $config['cashier_package'] : $config['kitchen_package'],
                    'format' => (string) ($job->printer?->paper_width_mm
                        ?: ($isCashier ? $config['cashier_format'] : $config['kitchen_format'])),
                    'is_reprint' => (bool) $job->is_reprint,
                    'payload' => $job->payload,
                ];
            })
            ->filter(fn (array $job) => filled($job['printer']) && filled($job['format']))
            ->sortBy(fn (array $job) => $job['station'] === 'cashier' ? 0 : 1)
            ->values()
            ->all();

        if ($jobs === []) {
            return null;
        }

        return [
            'url' => $config['url'],
            'transport' => $config['transport'],
            'cashier_transport' => $config['cashier_transport'] ?? 'intent',
            'kitchen_transport' => $config['kitchen_transport'] ?? 'http',
            'route' => $config['route'],
            'content_type' => $config['raw_content_type'],
            'cashier_package' => $config['cashier_package'],
            'kitchen_package' => $config['kitchen_package'],
            'ack_base' => url('/print/rawbt'),
            'jobs' => $jobs,
        ];
    }

    /**
     * ID job cetak terakhir untuk order ini (dipakai sebagai penanda "job baru").
     */
    public function latestJobId(Order $order): int
    {
        return (int) PrintJob::where('order_id', $order->id)->max('id');
    }

    public function createTestJob(Printer $printer): PrintJob
    {
        return PrintJob::create([
            'uuid' => (string) Str::uuid(),
            'order_id' => null,
            'printer_id' => $printer->id,
            'type' => 'test',
            'batch_no' => 1,
            'payload' => PrintFormatter::for($printer)->test(),
            'status' => 'pending',
            'next_attempt_at' => now(),
            'dedupe_key' => 'test:'.$printer->id.':'.Str::uuid(),
        ]);
    }
}
