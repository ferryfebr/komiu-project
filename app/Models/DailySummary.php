<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class DailySummary extends Model
{
    protected $fillable = [
        'date',
        'revenue',
        'orders_count',
        'items_sold',
        'void_count',
        'category_data',
        'sealed',
        'hpp_total',
        'last_paid_at',
        'last_paid_order_id',
    ];

    protected function casts(): array
    {
        return [
            'revenue' => 'integer',
            'hpp_total' => 'integer',
            'orders_count' => 'integer',
            'items_sold' => 'integer',
            'void_count' => 'integer',
            'category_data' => 'array',
            'sealed' => 'boolean',
            'last_paid_at' => 'datetime',
            'last_paid_order_id' => 'integer',
        ];
    }

    public static function addPaidOrder(Order $order): void
    {
        if (! $order->paid_at) {
            return;
        }

        $date = $order->paid_at->toDateString();

        DB::table('daily_summaries')->insertOrIgnore([
            'date' => $date,
            'revenue' => 0,
            'hpp_total' => 0,
            'orders_count' => 0,
            'items_sold' => 0,
            'void_count' => 0,
            'category_data' => json_encode([]),
            'sealed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary = static::query()->where('date', $date)->lockForUpdate()->firstOrFail();

        $categories = static::orderCategoryData((int) $order->id);

        $summary->revenue = (int) $summary->revenue + (int) $order->total;
        $summary->hpp_total = (int) $summary->hpp_total + static::orderHppTotal((int) $order->id);
        $summary->orders_count = (int) $summary->orders_count + 1;
        $summary->items_sold = (int) $summary->items_sold + array_sum(array_column($categories, 'qty'));
        $summary->category_data = static::mergeCategoryData($summary->category_data ?? [], $categories);
        static::markLatestPaid($summary, $order);
        $summary->save();
    }

    /**
     * Tambahkan order live yang belum tercatat pada ringkasan yang sudah sealed.
     */
    public static function syncSealedPaidOrders(string $date): int
    {
        $summary = static::query()->where('date', $date)->first();

        if (! $summary || ! $summary->sealed) {
            return 0;
        }

        $orders = Order::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->whereDate('paid_at', $date)
            ->when($summary->last_paid_at, function ($q) use ($summary) {
                $q->where(function ($q) use ($summary) {
                    $q->where('paid_at', '>', $summary->last_paid_at)
                        ->orWhere(function ($q) use ($summary) {
                            $q->where('paid_at', '=', $summary->last_paid_at);

                            if ($summary->last_paid_order_id) {
                                $q->where('id', '>', $summary->last_paid_order_id);
                            }
                        });
                });
            })
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        foreach ($orders as $order) {
            static::addPaidOrder($order);
        }

        return $orders->count();
    }

    /**
     * Kurangi ringkasan harian karena refund item pada order yang tetap lunas.
     *
     * @param  array<int, array{id:int, name:string, qty:int, revenue:int}>  $removedCategories
     */
    public static function applyRefund(Order $order, int $amount, array $removedCategories = [], int $hppAmount = 0): void
    {
        if (! $order->paid_at || $amount <= 0) {
            return;
        }

        $summary = static::query()->where('date', $order->paid_at->toDateString())->lockForUpdate()->first();
        if (! $summary) {
            return;
        }

        $summary->revenue = max(0, (int) $summary->revenue - $amount);
        $summary->hpp_total = max(0, (int) $summary->hpp_total - $hppAmount);
        $summary->items_sold = max(0, (int) $summary->items_sold - array_sum(array_column($removedCategories, 'qty')));
        $summary->category_data = static::mergeCategoryData($summary->category_data ?? [], $removedCategories, -1);
        $summary->save();
    }

    public static function removePaidOrder(Order $order): void
    {
        if (! $order->paid_at) {
            return;
        }

        $summary = static::query()->where('date', $order->paid_at->toDateString())->first();

        // Ringkasan yang belum sealed akan dihitung ulang dari order live.
        if (! $summary || ! $summary->sealed) {
            return;
        }

        $categories = static::orderCategoryData((int) $order->id);

        $summary->revenue = max(0, (int) $summary->revenue - (int) $order->total);
        $summary->hpp_total = max(0, (int) $summary->hpp_total - static::orderHppTotal((int) $order->id));
        $summary->orders_count = max(0, (int) $summary->orders_count - 1);
        $summary->items_sold = max(0, (int) $summary->items_sold - array_sum(array_column($categories, 'qty')));
        $summary->category_data = static::mergeCategoryData($summary->category_data ?? [], $categories, -1);
        $summary->save();
    }

    private static function markLatestPaid(DailySummary $summary, Order $order): void
    {
        if (! $order->paid_at) {
            return;
        }

        $isLater = ! $summary->last_paid_at
            || $order->paid_at->greaterThan($summary->last_paid_at)
            || ($order->paid_at->equalTo($summary->last_paid_at)
                && (int) $order->id > (int) $summary->last_paid_order_id);

        if ($isLater) {
            $summary->last_paid_at = $order->paid_at;
            $summary->last_paid_order_id = $order->id;
        }
    }

    /**
     * @return array<int, array{id:int, name:string, qty:int, revenue:int}>
     */
    /**
     * Ekspresi SQL HPP per baris item: pakai snapshot unit_hpp; bila belum ada
     * (transaksi lama sebelum fitur HPP), fallback ke HPP varian/menu saat ini.
     */
    public static function hppExpression(): string
    {
        return 'COALESCE(order_items.unit_hpp, menu_item_variants.hpp, menu_items.hpp, 0)';
    }

    /**
     * Isi hpp_total untuk ringkasan lama yang masih 0, dari order yang masih tersimpan.
     * Hanya menaikkan nilai (tidak menurunkan) dan tidak menyentuh kolom lain.
     */
    public static function backfillHppTotals(): int
    {
        $updated = 0;

        $summaries = static::query()->where('hpp_total', '<=', 0)->get(['id', 'date']);

        foreach ($summaries as $summary) {
            $date = $summary->date;
            $hasOrders = DB::table('orders')
                ->where('status', 'paid')
                ->whereDate('paid_at', $date)
                ->exists();

            if (! $hasOrders) {
                continue;
            }

            $hpp = (int) DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
                ->where('orders.status', 'paid')
                ->whereDate('orders.paid_at', $date)
                ->where('order_items.status', 'active')
                ->selectRaw('COALESCE(SUM('.self::hppExpression().' * order_items.qty), 0) as hpp')
                ->value('hpp');

            if ($hpp > 0) {
                static::query()->where('id', $summary->id)->update(['hpp_total' => $hpp]);
                $updated++;
            }
        }

        return $updated;
    }

    public static function orderHppTotal(int $orderId): int
    {
        return (int) DB::table('order_items')
            ->leftJoin('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
            ->where('order_items.order_id', $orderId)
            ->where('order_items.status', 'active')
            ->selectRaw('COALESCE(SUM('.self::hppExpression().' * order_items.qty), 0) as hpp')
            ->value('hpp');
    }

    private static function orderCategoryData(int $orderId): array
    {
        return DB::table('order_items')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->leftJoin('menu_item_variants', 'menu_item_variants.id', '=', 'order_items.variant_id')
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->where('order_items.order_id', $orderId)
            ->where('order_items.status', 'active')
            ->selectRaw('categories.id as id, categories.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue, COALESCE(SUM('.self::hppExpression().' * order_items.qty),0) as hpp')
            ->groupBy('categories.id', 'categories.name')
            ->get()
            ->map(fn ($cat) => [
                'id' => (int) $cat->id,
                'name' => (string) $cat->name,
                'qty' => (int) $cat->qty,
                'revenue' => (int) $cat->revenue,
                'hpp' => (int) $cat->hpp,
            ])
            ->all();
    }

    /**
     * @param  array<int, array{id:int, name:string, qty:int, revenue:int}>  $base
     * @param  array<int, array{id:int, name:string, qty:int, revenue:int}>  $delta
     * @return array<int, array{id:int, name:string, qty:int, revenue:int}>
     */
    private static function mergeCategoryData(array $base, array $delta, int $sign = 1): array
    {
        $merged = [];

        foreach ($base as $row) {
            $id = (int) ($row['id'] ?? 0);
            $merged[$id] ??= [
                'id' => $id,
                'name' => (string) ($row['name'] ?? '#'.$id),
                'qty' => (int) ($row['qty'] ?? 0),
                'revenue' => (int) ($row['revenue'] ?? 0),
                'hpp' => (int) ($row['hpp'] ?? 0),
            ];
        }

        foreach ($delta as $row) {
            $id = (int) ($row['id'] ?? 0);
            $merged[$id] ??= [
                'id' => $id,
                'name' => (string) ($row['name'] ?? '#'.$id),
                'qty' => 0,
                'revenue' => 0,
                'hpp' => 0,
            ];
            $merged[$id]['qty'] += $sign * (int) ($row['qty'] ?? 0);
            $merged[$id]['revenue'] += $sign * (int) ($row['revenue'] ?? 0);
            $merged[$id]['hpp'] += $sign * (int) ($row['hpp'] ?? 0);
        }

        return array_values(array_filter(
            $merged,
            fn (array $row) => $row['qty'] > 0 || $row['revenue'] > 0
        ));
    }
}
