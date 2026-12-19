<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->json('category_data')->nullable()->after('void_count');
        });

        foreach (DB::table('daily_summaries')->orderBy('date')->get() as $summary) {
            $rows = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
                ->join('categories', 'categories.id', '=', 'menu_items.category_id')
                ->where('orders.status', 'paid')
                ->whereDate('orders.paid_at', $summary->date)
                ->where('order_items.status', 'active')
                ->selectRaw('categories.id as id, categories.name as name, SUM(order_items.qty) as qty, SUM(order_items.unit_price * order_items.qty) as revenue')
                ->groupBy('categories.id', 'categories.name')
                ->get()
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'qty' => (int) $row->qty,
                    'revenue' => (int) $row->revenue,
                ])
                ->values()
                ->all();

            DB::table('daily_summaries')->where('id', $summary->id)->update([
                'category_data' => json_encode($rows),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->dropColumn('category_data');
        });
    }
};
