<?php

namespace App\Services;

use App\Models\MenuItem;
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
     * Printer tujuan tiket kitchen / bar.
     *
     * Di mode bridge (tablet), printer station harus berupa printer tablet (bluetooth).
     * Bila printer station yang aktif justru printer LAN, tiket memakai printer kasir.
     */
    private function stationPrinter(string $station): ?Printer
    {
        // Bar berada satu area dengan kasir: tiket bar dicetak di printer kasir.
        if ($station === 'bar') {
            return Printer::cashier() ?? Printer::kitchen();
        }

        // Kitchen punya printer sendiri; fallback ke kasir bila belum diatur.
        return Printer::kitchen() ?? Printer::cashier();
    }

    /**
     * Pisahkan item berdasarkan station kategori menu lalu kelompokkan per printer.
     *
     * @param  iterable<int, mixed>  $items
     * @return array<int, array{printer: Printer, items: array<int, mixed>, station: string}>
     */
    private function groupItemsByPrinter(Order $order, iterable $items): array
    {
        $items = collect($items)->filter()->values();
        if ($items->isEmpty()) {
            return [];
        }

        $menuIds = $items->pluck('menu_item_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $stations = MenuItem::query()
            ->with('category')
            ->whereIn('id', $menuIds)
            ->get()
            ->mapWithKeys(fn ($menu) => [(int) $menu->id => $menu->category?->station ?? 'kitchen'])
            ->all();

        $groups = [];

        foreach ($items as $item) {
            $station = $stations[(int) ($item->menu_item_id ?? 0)] ?? 'kitchen';
            if (! in_array($station, ['kitchen', 'bar'], true)) {
                $station = 'kitchen';
            }

            $printer = $this->stationPrinter($station);
            if (! $printer) {
                continue;
            }

            $key = $station.':'.$printer->id;
            $groups[$key] ??= ['printer' => $printer, 'items' => [], 'station' => $station];
            $groups[$key]['items'][] = $item;
        }

        return array_values($groups);
    }

    public function createKitchenJobs(Order $order, int $batchNo = 1, string $type = 'kitchen'): ?PrintJob
    {
        $order->loadMissing(['items.menuItem.category', 'items.modifiers.option', 'cashier']);

        $items = $order->items
            ->where('status', 'active')
            ->where('batch_no', $batchNo);

        if ($items->isEmpty()) {
            return null;
        }

        $first = null;

        foreach ($this->groupItemsByPrinter($order, $items) as $group) {
            $printer = $group['printer'];
            $groupItems = collect($group['items']);

            $job = PrintJob::firstOrCreate(
                ['dedupe_key' => "order:{$order->id}:batch:{$batchNo}:station:{$group['station']}:printer:{$printer->id}:{$type}"],
                [
                    'uuid' => (string) Str::uuid(),
                    'order_id' => $order->id,
                    'printer_id' => $printer->id,
                    'type' => $type,
                    'batch_no' => $batchNo,
                    'payload' => PrintFormatter::for($printer)->kitchen($order, $groupItems, $type, $group['station']),
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                ]
            );

            $this->dispatchLan($job);
            $first = $job;
        }

        return $first;
    }

    public function createKitchenJobForItems(Order $order, iterable $items, string $type = 'kitchen_add', ?int $batchNo = null): ?PrintJob
    {
        $order->loadMissing('cashier');
        $batchNo ??= max(1, (int) $order->items()->max('batch_no'));

        $first = null;

        foreach ($this->groupItemsByPrinter($order, $items) as $group) {
            $printer = $group['printer'];
            $groupItems = collect($group['items']);

            $job = PrintJob::create([
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printer->id,
                'type' => $type,
                'batch_no' => $batchNo,
                'payload' => PrintFormatter::for($printer)->kitchen($order, $groupItems, $type, $group['station']),
                'status' => 'pending',
                'next_attempt_at' => now(),
                'dedupe_key' => "order:{$order->id}:batch:{$batchNo}:station:{$group['station']}:printer:{$printer->id}:{$type}:".Str::uuid(),
            ]);

            $this->dispatchLan($job);
            $first = $job;
        }

        return $first;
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
        $order->loadMissing(['items.menuItem.category', 'items.modifiers.option', 'cashier']);

        $items = $order->items->where('status', 'active');
        if ($items->isEmpty()) {
            return;
        }

        foreach ($this->groupItemsByPrinter($order, $items) as $group) {
            $printer = $group['printer'];
            $groupItems = collect($group['items']);

            $job = PrintJob::create([
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'printer_id' => $printer->id,
                'type' => 'void',
                'batch_no' => (int) $order->items->max('batch_no'),
                'payload' => PrintFormatter::for($printer)->kitchen($order, $groupItems, 'void', $group['station']),
                'status' => 'pending',
                'next_attempt_at' => now(),
                'dedupe_key' => "order:{$order->id}:void:station:{$group['station']}:printer:{$printer->id}:".Str::uuid(),
            ]);

            $this->dispatchLan($job);
        }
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
                if (! in_array($station, ['cashier', 'kitchen'], true)) {
                    $station = in_array($job->type, ['receipt', 'test'], true) ? 'cashier' : 'kitchen';
                }

                $isCashier = $station === 'cashier';
                $transport = $isCashier
                    ? ($config['cashier_transport'] ?? 'intent')
                    : ($config['kitchen_transport'] ?? 'http');
                $printerName = $isCashier ? $config['cashier_printer'] : $config['kitchen_printer'];
                $package = $isCashier ? $config['cashier_package'] : $config['kitchen_package'];
                $fallbackFormat = $isCashier ? $config['cashier_format'] : $config['kitchen_format'];

                return [
                    'uuid' => $job->uuid,
                    'type' => $job->type,
                    'station' => $station,
                    'transport' => $transport,
                    'printer' => $printerName,
                    'package' => $package,
                    'format' => (string) ($job->printer?->paper_width_mm ?: $fallbackFormat),
                    'is_reprint' => (bool) $job->is_reprint,
                    'payload' => $job->payload,
                ];
            })
            ->filter(fn (array $job) => filled($job['printer']) && filled($job['format']))
            // Tiket dapur/bar dulu, struk kasir paling akhir.
            ->sortBy(fn (array $job) => $job['type'] === 'receipt' ? 2 : 1)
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
