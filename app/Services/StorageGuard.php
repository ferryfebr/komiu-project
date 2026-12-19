<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DailySummary;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menjaga storage tetap terkendali dengan membatasi jumlah baris data.
 * Saat jumlah melewati batas, baris tertua dihapus (FIFO).
 * Ringkasan harian (daily_summaries) TIDAK dihapus agar dashboard all-time tetap utuh.
 */
class StorageGuard
{
    public const DEFAULT_ACTIVITY_LIMIT = 20000;

    public const DEFAULT_ORDER_LIMIT = 15000;

    public const DEFAULT_SHIFT_LIMIT = 5000;

    public static function activityLimit(): int
    {
        return max(100, (int) Setting::get('retention_activity_logs', (string) self::DEFAULT_ACTIVITY_LIMIT));
    }

    public static function orderLimit(): int
    {
        return max(100, (int) Setting::get('retention_orders', (string) self::DEFAULT_ORDER_LIMIT));
    }

    public static function quotaMb(): int
    {
        return max(64, (int) Setting::get('storage_quota_mb', '2048'));
    }

    public static function shiftLimit(): int
    {
        return max(100, (int) Setting::get('retention_shifts', (string) self::DEFAULT_SHIFT_LIMIT));
    }

    /**
     * @return array{used:int, quota:int, files:int, database:int, percent:float, free:int}
     */
    public function usage(): array
    {
        return Cache::remember('storage_usage', 300, function () {
            $files = $this->directorySize(base_path(), ['node_modules', '.git', 'vendor\\bin']);
            $database = $this->databaseSize();
            $used = $files + $database;
            $quota = self::quotaMb() * 1024 * 1024;

            return [
                'used' => $used,
                'quota' => $quota,
                'files' => $files,
                'database' => $database,
                'percent' => round($used / max(1, $quota) * 100, 1),
                'free' => max(0, $quota - $used),
            ];
        });
    }

    /**
     * @param  array<int, string>  $exclude
     */
    private function directorySize(string $path, array $exclude = []): int
    {
        if (! is_dir($path)) {
            return 0;
        }

        $size = 0;

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $relative = str_replace($path.DIRECTORY_SEPARATOR, '', $file->getPathname());

                foreach ($exclude as $excluded) {
                    if (str_starts_with($relative, $excluded.DIRECTORY_SEPARATOR) || str_starts_with($relative, $excluded.'/')) {
                        continue 2;
                    }
                }

                $size += (int) $file->getSize();
            }
        } catch (\Throwable) {
            return $size;
        }

        return $size;
    }

    private function databaseSize(): int
    {
        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();

            if ($driver === 'sqlite') {
                $database = $connection->getDatabaseName();

                return is_file($database) ? (int) filesize($database) : 0;
            }

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $row = DB::selectOne(
                    'select coalesce(sum(data_length + index_length), 0) as size from information_schema.tables where table_schema = ?',
                    [$connection->getDatabaseName()]
                );

                return (int) ($row->size ?? 0);
            }
        } catch (\Throwable) {
            return 0;
        }

        return 0;
    }

    /**
     * @return array{logs_removed:int, orders_removed:int, payloads_cleared:int, summaries:int}
     */
    public function run(): array
    {
        $payloads = $this->clearPrintedPayloads();
        $summaries = $this->archiveDailySummaries();
        $logsRemoved = $this->trimActivityLogs();
        $ordersRemoved = $this->trimOrders();
        $shiftsRemoved = $this->trimShifts();
        $failedRemoved = $this->trimFailedJobs();
        $this->trimExpiredSessions();

        return [
            'logs_removed' => $logsRemoved,
            'orders_removed' => $ordersRemoved,
            'shifts_removed' => $shiftsRemoved,
            'failed_jobs_removed' => $failedRemoved,
            'payloads_cleared' => $payloads,
            'summaries' => $summaries,
        ];
    }

    public function clearActivityLogs(): int
    {
        return ActivityLog::query()->delete();
    }

    /**
     * Kosongkan seluruh log aktivitas, transaksi selesai (lunas/batal), dan
     * riwayat shift tertutup. Ringkasan harian di-seal lebih dulu agar
     * dashboard all-time tidak hilang. Order terbuka tetap aman.
     *
     * @return array{logs:int, orders:int, shifts:int}
     */
    public function purgeHistory(): array
    {
        $this->sealAllOrderDates(true);

        $orderIds = Order::whereIn('status', ['paid', 'void'])->pluck('id');
        $orders = $orderIds->count();

        if ($orders > 0) {
            Payment::whereIn('order_id', $orderIds)->delete();
            Order::whereIn('id', $orderIds)->delete();
        }

        $shifts = Shift::whereNotNull('closed_at')
            ->whereDoesntHave('orders')
            ->delete();

        $logs = $this->clearActivityLogs();

        return [
            'logs' => $logs,
            'orders' => $orders,
            'shifts' => $shifts,
        ];
    }

    private function sealAllOrderDates(bool $includeToday = false): void
    {
        $query = Order::whereIn('status', ['paid', 'void']);

        if (! $includeToday) {
            $startOfToday = now()->startOfDay();

            $query->where(function ($q) use ($startOfToday) {
                $q->where('paid_at', '<', $startOfToday)
                    ->orWhere('voided_at', '<', $startOfToday);
            });
        }

        $dates = $query
            ->selectRaw('DATE(COALESCE(paid_at, voided_at, opened_at)) as d')
            ->groupBy('d')
            ->pluck('d');

        foreach ($dates as $date) {
            if ($date) {
                $this->sealDate(substr((string) $date, 0, 10));
            }
        }
    }

    public function trimFailedJobs(int $keep = 1000): int
    {
        $total = DB::table('failed_jobs')->count();

        if ($total <= $keep) {
            return 0;
        }

        $cutoffId = DB::table('failed_jobs')->orderByDesc('id')->skip($keep)->value('id');

        if (! $cutoffId) {
            return 0;
        }

        return DB::table('failed_jobs')->where('id', '<=', $cutoffId)->delete();
    }

    public function trimExpiredSessions(): int
    {
        $lifetime = (int) config('session.lifetime', 120);

        return DB::table('sessions')
            ->where('last_activity', '<', now()->subMinutes($lifetime)->getTimestamp())
            ->delete();
    }

    public function trimActivityLogs(?int $limit = null): int
    {
        $limit ??= self::activityLimit();
        $total = ActivityLog::count();

        if ($total <= $limit) {
            return 0;
        }

        $cutoffId = ActivityLog::orderByDesc('id')->skip($limit)->value('id');

        if (! $cutoffId) {
            return 0;
        }

        return ActivityLog::where('id', '<=', $cutoffId)->delete();
    }

    /**
     * Hanya transaksi final (lunas/batal) yang dipangkas. Order terbuka selalu aman.
     * Hanya hari yang sudah lewat (< hari ini) yang dipangkas, dan ringkasan harinya
     * di-seal lebih dulu agar dashboard all-time tidak hilang.
     */
    public function trimOrders(?int $limit = null): int
    {
        $limit ??= self::orderLimit();

        $finalQuery = Order::whereIn('status', ['paid', 'void']);
        $total = (clone $finalQuery)->count();

        if ($total <= $limit) {
            return 0;
        }

        $excess = $total - $limit;
        $startOfToday = now()->startOfDay();

        $candidates = (clone $finalQuery)
            ->where(function ($q) use ($startOfToday) {
                $q->where('paid_at', '<', $startOfToday)
                    ->orWhere('voided_at', '<', $startOfToday);
            })
            ->orderBy('id')
            ->limit($excess)
            ->get(['id', 'status', 'paid_at', 'voided_at']);

        if ($candidates->isEmpty()) {
            return 0;
        }

        $dates = $candidates
            ->map(function (Order $order) {
                $timestamp = $order->status === 'void' ? $order->voided_at : $order->paid_at;

                return $timestamp ? Carbon::parse($timestamp)->toDateString() : null;
            })
            ->filter()
            ->unique();

        foreach ($dates as $date) {
            $this->sealDate((string) $date);
        }

        $ids = $candidates->pluck('id');

        Payment::whereIn('order_id', $ids)->delete();

        return Order::whereIn('id', $ids)->delete();
    }

    /**
     * Rekap satu hari dari order mentah lalu tandai sealed (tidak akan dihitung ulang).
     */
    private function sealDate(string $date): void
    {
        $existing = DailySummary::where('date', $date)->first();

        if ($existing && $existing->sealed) {
            if ($date === now()->toDateString()) {
                DailySummary::syncSealedPaidOrders($date);
            }

            return;
        }

        $paid = Order::where('status', 'paid')->whereDate('paid_at', $date);
        $revenue = (int) (clone $paid)->sum('total');
        $ordersCount = (int) (clone $paid)->count();
        $hppTotal = (int) DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
            ->where('orders.status', 'paid')
            ->whereDate('orders.paid_at', $date)
            ->where('order_items.status', 'active')
            ->selectRaw('COALESCE(SUM('.DailySummary::hppExpression().' * order_items.qty), 0) as hpp')
            ->value('hpp');
        $latest = (clone $paid)->orderByDesc('paid_at')->orderByDesc('id')->first(['paid_at', 'id']);

        $categories = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('orders.status', 'paid')
            ->whereDate('orders.paid_at', $date)
            ->where('order_items.status', 'active')
            ->selectRaw('categories.id as id, categories.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue, COALESCE(SUM('.DailySummary::hppExpression().' * order_items.qty),0) as hpp')
            ->groupBy('categories.id', 'categories.name')
            ->get()
            ->map(fn ($cat) => [
                'id' => (int) $cat->id,
                'name' => $cat->name,
                'qty' => (int) $cat->qty,
                'revenue' => (int) $cat->revenue,
                'hpp' => (int) $cat->hpp,
            ])
            ->values()
            ->all();

        DailySummary::updateOrCreate(
            ['date' => $date],
            [
                'revenue' => $revenue,
                'hpp_total' => $hppTotal,
                'orders_count' => $ordersCount,
                'items_sold' => array_sum(array_column($categories, 'qty')),
                'void_count' => Order::where('status', 'void')->whereDate('voided_at', $date)->count(),
                'category_data' => $categories,
                'sealed' => true,
                'last_paid_at' => $latest?->paid_at,
                'last_paid_order_id' => $latest?->id,
            ]
        );
    }

    public function clearPrintedPayloads(): int
    {
        return PrintJob::where('status', 'printed')
            ->whereNotNull('payload')
            ->update(['payload' => null]);
    }

    /**
     * Pangkas shift lama yang sudah ditutup. Shift yang masih dirujuk order
     * tidak dihapus agar relasi transaksi tetap valid.
     */
    public function trimShifts(?int $limit = null): int
    {
        $limit ??= self::shiftLimit();
        $total = Shift::whereNotNull('closed_at')->count();

        if ($total <= $limit) {
            return 0;
        }

        $excess = $total - $limit;

        $ids = Shift::whereNotNull('closed_at')
            ->whereDoesntHave('orders')
            ->orderBy('id')
            ->limit($excess)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return Shift::whereIn('id', $ids)->delete();
    }

    /**
     * Menyimpan/memperbarui ringkasan harian dari order PAID yang ada.
     * Ringkasan tetap tersimpan meski order detail dipangkas.
     */
    public function archiveDailySummaries(?int $maxDays = 30): int
    {
        $rows = Order::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subDays($maxDays)->startOfDay())
            ->selectRaw('DATE(paid_at) as d, SUM(total) as revenue, COUNT(*) as cnt')
            ->groupBy('d')
            ->orderBy('d')
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            $date = substr((string) $row->d, 0, 10);
            $existing = DailySummary::where('date', $date)->first();

            if ($existing && $existing->sealed) {
                if ($date === now()->toDateString()) {
                    DailySummary::syncSealedPaidOrders($date);
                }

                continue;
            }

            $categories = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
                ->join('categories', 'categories.id', '=', 'menu_items.category_id')
                ->where('orders.status', 'paid')
                ->whereDate('orders.paid_at', $row->d)
                ->where('order_items.status', 'active')
                ->selectRaw('categories.id as id, categories.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue, COALESCE(SUM('.DailySummary::hppExpression().' * order_items.qty),0) as hpp')
                ->groupBy('categories.id', 'categories.name')
                ->get()
                ->map(fn ($cat) => [
                    'id' => (int) $cat->id,
                    'name' => $cat->name,
                    'qty' => (int) $cat->qty,
                    'revenue' => (int) $cat->revenue,
                    'hpp' => (int) $cat->hpp,
                ])
                ->values()
                ->all();

            $items = array_sum(array_column($categories, 'qty'));
            $hppTotal = array_sum(array_column($categories, 'hpp'));

            $voids = Order::where('status', 'void')->whereDate('voided_at', $row->d)->count();
            $latest = Order::where('status', 'paid')->whereDate('paid_at', $row->d)->orderByDesc('paid_at')->orderByDesc('id')->first(['paid_at', 'id']);

            DailySummary::updateOrCreate(
                ['date' => substr((string) $row->d, 0, 10)],
                [
                    'revenue' => (int) $row->revenue,
                    'hpp_total' => (int) $hppTotal,
                    'orders_count' => (int) $row->cnt,
                    'items_sold' => (int) $items,
                    'void_count' => $voids,
                    'category_data' => $categories,
                    'sealed' => false,
                    'last_paid_at' => $latest?->paid_at,
                    'last_paid_order_id' => $latest?->id,
                ]
            );

            $count++;
        }

        return $count;
    }

    /**
     * @return array{activity_logs:int, activity_limit:int, orders:int, order_limit:int, shifts:int, shift_limit:int, print_jobs:int, summaries:int}
     */
    public function stats(): array
    {
        return [
            'activity_logs' => ActivityLog::count(),
            'activity_limit' => self::activityLimit(),
            'orders' => Order::whereIn('status', ['paid', 'void'])->count(),
            'order_limit' => self::orderLimit(),
            'shifts' => Shift::whereNotNull('closed_at')->count(),
            'shift_limit' => self::shiftLimit(),
            'print_jobs' => PrintJob::count(),
            'summaries' => DailySummary::count(),
        ];
    }
}
