<?php

use App\Models\DailySummary;
use App\Models\Order;
use App\Models\PrintJob;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->unsignedBigInteger('revenue')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('items_sold')->default(0);
            $table->unsignedInteger('void_count')->default(0);
            $table->timestamps();
        });

        $now = now();

        Order::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->selectRaw('DATE(paid_at) as d, SUM(total) as revenue, COUNT(*) as cnt')
            ->groupBy('d')
            ->orderBy('d')
            ->get()
            ->each(function ($row) use ($now) {
                $items = DB::table('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->where('orders.status', 'paid')
                    ->whereDate('orders.paid_at', $row->d)
                    ->where('order_items.status', 'active')
                    ->sum('order_items.qty');

                $voids = Order::where('status', 'void')
                    ->whereDate('voided_at', $row->d)
                    ->count();

                DailySummary::create([
                    'date' => $row->d,
                    'revenue' => (int) $row->revenue,
                    'orders_count' => (int) $row->cnt,
                    'items_sold' => (int) $items,
                    'void_count' => $voids,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });

        if (Schema::hasTable('settings')) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'retention_activity_logs'],
                ['value' => '20000', 'created_at' => $now, 'updated_at' => $now]
            );
            DB::table('settings')->updateOrInsert(
                ['key' => 'retention_orders'],
                ['value' => '15000', 'created_at' => $now, 'updated_at' => $now]
            );
        }

        PrintJob::query()
            ->where('status', 'printed')
            ->whereNotNull('payload')
            ->update(['payload' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_summaries');
    }
};
