<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DailySummary;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Services\StorageGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $today = now()->startOfDay();
        $canViewReports = $user->hasPermission('reports.view');
        $canViewProfit = $user->hasPermission('profit.view');
        $canManagePrinters = $user->hasPermission('printers.manage');
        $canViewHpp = $user->hasPermission('hpp.view');

        $range = $request->query('range');
        $fromInput = $request->date('from');
        $toInput = $request->date('to');

        if (! $canViewReports) {
            $range = 'today';
            $fromInput = null;
            $toInput = null;
        } elseif ($fromInput || $toInput) {
            $range = $range ?: 'custom';
        } elseif (! in_array($range, ['7d', '1m', 'all'], true)) {
            $range = 'today';
        }

        [$from, $to, $preset] = match ($range) {
            '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay(), '7d'],
            '1m' => [now()->subDays(29)->startOfDay(), now()->endOfDay(), '1m'],
            'all' => [null, now()->endOfDay(), 'all'],
            'custom' => [
                ($fromInput ?: $toInput)->copy()->startOfDay(),
                ($toInput ?: $fromInput)->copy()->endOfDay(),
                'custom',
            ],
            default => [$today, now()->endOfDay(), 'today'],
        };

        if ($from && $to && $from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $status = $request->query('status');
        if (! in_array($status, ['paid', 'open', 'void', 'refund', 'all'], true)) {
            $status = 'paid';
        }
        if (! $canViewReports) {
            $status = 'paid';
        }

        $statusLabel = match ($status) {
            'open' => 'open bill (belum lunas)',
            'void' => 'transaksi batal',
            'refund' => 'refund',
            'all' => 'semua status',
            default => 'lunas',
        };

        // Pastikan ringkasan harian terbaru tersedia agar data lama tetap terhitung
        // walau detail transaksinya sudah dipangkas auto-clean.
        app(StorageGuard::class)->archiveDailySummaries(30);

        // Lengkapi HPP ringkasan lama (transaksi sebelum fitur HPP) tanpa mengubah data.
        DailySummary::backfillHppTotals();

        $summariesInRange = DailySummary::query()
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString());

        $revenue = 0;
        $hppTotal = 0;
        $ordersCount = 0;

        $categoryQty = [];
        $categoryRevenue = [];
        $categoryNames = [];

        $mergeCategoryRows = function (iterable $rows) use (&$categoryQty, &$categoryRevenue, &$categoryNames): void {
            foreach ($rows as $categoryRow) {
                $categoryId = (int) ($categoryRow['id'] ?? 0);
                $categoryQty[$categoryId] = ($categoryQty[$categoryId] ?? 0) + (int) ($categoryRow['qty'] ?? 0);
                $categoryRevenue[$categoryId] = ($categoryRevenue[$categoryId] ?? 0) + (int) ($categoryRow['revenue'] ?? 0);
                $categoryNames[$categoryId] = $categoryRow['name'] ?? ('#'.$categoryId);
            }
        };

        if (in_array($status, ['paid', 'all'], true)) {
            $revenue += (int) (clone $summariesInRange)->sum('revenue');
            $hppTotal += (int) (clone $summariesInRange)->sum('hpp_total');
            $ordersCount += (int) (clone $summariesInRange)->sum('orders_count');

            foreach ((clone $summariesInRange)->get(['category_data']) as $summaryRow) {
                $mergeCategoryRows($summaryRow->category_data ?? []);
            }
        }

        $openQuery = Order::query()
            ->where('status', 'open')
            ->when($from, fn ($q) => $q->where('opened_at', '>=', $from))
            ->where('opened_at', '<=', $to);

        if (in_array($status, ['open', 'all'], true)) {
            $revenue += (int) (clone $openQuery)->sum('total');
            $ordersCount += (int) (clone $openQuery)->count();

            $hppTotal += (int) DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
                ->where('orders.status', 'open')
                ->when($from, fn ($q) => $q->where('orders.opened_at', '>=', $from))
                ->where('orders.opened_at', '<=', $to)
                ->where('order_items.status', 'active')
                ->selectRaw('COALESCE(SUM('.DailySummary::hppExpression().' * order_items.qty), 0) as hpp')
                ->value('hpp');

            $openCategoryRows = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->join('categories', 'categories.id', '=', 'menu_items.category_id')
                ->where('orders.status', 'open')
                ->when($from, fn ($q) => $q->where('orders.opened_at', '>=', $from))
                ->where('orders.opened_at', '<=', $to)
                ->where('order_items.status', 'active')
                ->selectRaw('categories.id as id, categories.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue')
                ->groupBy('categories.id', 'categories.name')
                ->get()
                ->map(fn ($cat) => [
                    'id' => (int) $cat->id,
                    'name' => (string) $cat->name,
                    'qty' => (int) $cat->qty,
                    'revenue' => (int) $cat->revenue,
                ])
                ->all();

            $mergeCategoryRows($openCategoryRows);
        }

        if ($status === 'void') {
            $voidQuery = Order::query()
                ->where('status', 'void')
                ->when($from, fn ($q) => $q->where('voided_at', '>=', $from))
                ->where('voided_at', '<=', $to);

            $revenue += (int) (clone $voidQuery)->sum('total');
            $ordersCount += (int) (clone $voidQuery)->count();
        }

        if ($status === 'refund') {
            $refundQuery = Order::query()
                ->where('status', 'paid')
                ->where('refund_total', '>', 0)
                ->when($from, fn ($q) => $q->where('paid_at', '>=', $from))
                ->where('paid_at', '<=', $to);

            $revenue += (int) (clone $refundQuery)->sum('refund_total');
            $ordersCount += (int) (clone $refundQuery)->count();

            $hppTotal += (int) DB::table('order_refunds')
                ->join('orders', 'orders.id', '=', 'order_refunds.order_id')
                ->where('orders.status', 'paid')
                ->where('orders.refund_total', '>', 0)
                ->when($from, fn ($q) => $q->where('orders.paid_at', '>=', $from))
                ->where('orders.paid_at', '<=', $to)
                ->sum('order_refunds.hpp');
        }

        $netRevenue = max(0, $revenue - $hppTotal);

        $soldByCategory = collect($categoryQty);

        $categoryItems = [];

        $mergeItemRows = function (iterable $rows) use (&$categoryItems): void {
            foreach ($rows as $row) {
                $categoryId = (int) $row->category_id;
                $itemId = (int) $row->menu_item_id;
                $categoryItems[$categoryId] ??= [];
                $categoryItems[$categoryId][$itemId] ??= [
                    'name' => (string) $row->name,
                    'qty' => 0,
                    'revenue' => 0,
                ];
                $categoryItems[$categoryId][$itemId]['qty'] += (int) $row->qty;
                $categoryItems[$categoryId][$itemId]['revenue'] += (int) $row->revenue;
            }
        };

        $itemDetail = function (string $orderStatus, string $dateColumn) use ($from, $to) {
            return DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->where('orders.status', $orderStatus)
                ->where('order_items.status', 'active')
                ->when($from, fn ($q) => $q->where('orders.'.$dateColumn, '>=', $from))
                ->where('orders.'.$dateColumn, '<=', $to)
                ->selectRaw('menu_items.category_id as category_id, menu_items.id as menu_item_id, menu_items.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue')
                ->groupBy('menu_items.category_id', 'menu_items.id', 'menu_items.name')
                ->get();
        };

        if (in_array($status, ['paid', 'all'], true)) {
            $mergeItemRows($itemDetail('paid', 'paid_at'));
        }

        if (in_array($status, ['open', 'all'], true)) {
            $mergeItemRows($itemDetail('open', 'opened_at'));
        }

        foreach ($categoryItems as $categoryId => $items) {
            usort($items, fn ($a, $b) => $b['qty'] <=> $a['qty']);
            $categoryItems[$categoryId] = $items;
        }

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        $seriesStart = $from ? $from->copy()->startOfDay() : $this->seriesStartFor($status, $to);
        $seriesStart = $seriesStart->greaterThan($to) ? $to->copy()->startOfDay() : $seriesStart;
        $spanDays = $seriesStart->diffInDays($to->copy()->startOfDay()) + 1;

        $daily = [];

        $addDaily = function (iterable $rows) use (&$daily): void {
            foreach ($rows as $date => $value) {
                $key = substr((string) $date, 0, 10);
                $daily[$key] = (int) ($daily[$key] ?? 0) + (int) $value;
            }
        };

        if (in_array($status, ['paid', 'all'], true)) {
            $addDaily(DailySummary::query()
                ->whereDate('date', '>=', $seriesStart->toDateString())
                ->whereDate('date', '<=', $to->toDateString())
                ->pluck('revenue', 'date')
                ->all());
        }

        if (in_array($status, ['open', 'all'], true)) {
            $openDaily = Order::query()
                ->where('status', 'open')
                ->where('opened_at', '>=', $seriesStart)
                ->where('opened_at', '<=', $to)
                ->selectRaw('DATE(opened_at) as d, SUM(total) as revenue')
                ->groupBy('d')
                ->pluck('revenue', 'd')
                ->all();

            $addDaily($openDaily);
        }

        if ($status === 'void') {
            $voidDaily = Order::query()
                ->where('status', 'void')
                ->where('voided_at', '>=', $seriesStart)
                ->where('voided_at', '<=', $to)
                ->selectRaw('DATE(voided_at) as d, SUM(total) as revenue')
                ->groupBy('d')
                ->pluck('revenue', 'd')
                ->all();

            $addDaily($voidDaily);
        }

        if ($status === 'refund') {
            $refundDaily = Order::query()
                ->where('status', 'paid')
                ->where('refund_total', '>', 0)
                ->where('paid_at', '>=', $seriesStart)
                ->where('paid_at', '<=', $to)
                ->selectRaw('DATE(paid_at) as d, SUM(refund_total) as revenue')
                ->groupBy('d')
                ->pluck('revenue', 'd')
                ->all();

            $addDaily($refundDaily);
        }

        $series = [];
        if ($spanDays <= 31) {
            for ($i = 0; $i < $spanDays; $i++) {
                $day = $seriesStart->copy()->addDays($i);
                $series[] = [
                    'label' => $day->translatedFormat('D'),
                    'date' => $day->format('d/m'),
                    'value' => (int) ($daily[$day->format('Y-m-d')] ?? 0),
                ];
            }
        } else {
            $monthly = [];
            foreach ($daily as $date => $value) {
                $key = substr((string) $date, 0, 7);
                $monthly[$key] = (int) ($monthly[$key] ?? 0) + (int) $value;
            }

            $cursor = $seriesStart->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $key = $cursor->format('Y-m');
                $series[] = [
                    'label' => $cursor->translatedFormat('M'),
                    'date' => $cursor->format('m/Y'),
                    'value' => (int) ($monthly[$key] ?? 0),
                ];
                $cursor->addMonth();
            }
        }

        $byCategory = collect($categoryRevenue)
            ->map(fn ($total, $categoryId) => (object) [
                'name' => $categoryNames[$categoryId] ?? ('#'.$categoryId),
                'total' => (int) $total,
            ])
            ->sortByDesc('total')
            ->values();

        $methodTotals = array_fill_keys(Payment::METHODS, 0);
        if (in_array($status, ['paid', 'all'], true)) {
            $methodRows = Payment::query()
                ->join('orders', 'orders.id', '=', 'payments.order_id')
                ->where('orders.status', 'paid')
                ->when($from, fn ($q) => $q->where('orders.paid_at', '>=', $from))
                ->where('orders.paid_at', '<=', $to)
                ->selectRaw('payments.method as method, SUM(payments.amount) as total')
                ->groupBy('payments.method')
                ->pluck('total', 'method');

            foreach ($methodRows as $method => $total) {
                if (array_key_exists((string) $method, $methodTotals)) {
                    $methodTotals[(string) $method] = (int) $total;
                }
            }
        }

        $methodLabels = Payment::methodOptions();

        $recentOrders = Order::with('cashier')
            ->when(! $user->hasPermission('orders.view_all'), fn ($q) => $q->where('cashier_id', $user->id))
            ->latest('opened_at')
            ->limit(8)
            ->get();
        $failedJobs = PrintJob::where('status', 'failed')->count();
        $pendingJobs = PrintJob::whereIn('status', ['pending', 'claimed'])->count();

        $filters = [
            'range' => $preset,
            'status' => $status,
            'from' => $from?->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ];

        $rangeLabel = match ($preset) {
            'today' => 'hari ini',
            '7d' => '7 hari terakhir',
            '1m' => '30 hari terakhir',
            'all' => 'semua waktu',
            default => $from->translatedFormat('d M Y').' - '.$to->translatedFormat('d M Y'),
        };

        return view('dashboard', compact(
            'revenue', 'netRevenue', 'hppTotal', 'ordersCount', 'soldByCategory', 'categoryItems', 'categories',
            'series', 'byCategory', 'recentOrders', 'failedJobs', 'pendingJobs',
            'filters', 'rangeLabel', 'status', 'statusLabel',
            'methodTotals', 'methodLabels',
            'canViewReports', 'canViewProfit', 'canManagePrinters', 'canViewHpp'
        ));
    }

    private function firstSummaryDay(Carbon $to): Carbon
    {
        $first = DailySummary::min('date');
        if (! $first) {
            return $to->copy()->startOfDay();
        }

        return Carbon::parse($first)->startOfDay();
    }

    private function seriesStartFor(string $status, Carbon $to): Carbon
    {
        if (in_array($status, ['paid', 'all'], true)) {
            return $this->firstSummaryDay($to);
        }

        $query = match ($status) {
            'open' => Order::query()->where('status', 'open')->selectRaw('MIN(opened_at) as d'),
            'void' => Order::query()->where('status', 'void')->selectRaw('MIN(COALESCE(voided_at, opened_at)) as d'),
            'refund' => Order::query()->where('status', 'paid')->where('refund_total', '>', 0)->selectRaw('MIN(paid_at) as d'),
            default => null,
        };

        $first = $query?->first()?->d;

        return $first ? Carbon::parse((string) $first)->startOfDay() : $to->copy()->startOfDay();
    }
}
