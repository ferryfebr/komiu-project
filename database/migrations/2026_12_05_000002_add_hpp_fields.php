<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->unsignedBigInteger('hpp')->nullable();
        });

        Schema::table('menu_item_variants', function (Blueprint $table) {
            $table->unsignedBigInteger('hpp')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_hpp')->nullable();
        });

        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->unsignedBigInteger('hpp_total')->default(0);
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->unsignedBigInteger('hpp')->default(0);
            $table->unsignedInteger('qty')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('hpp');
        });

        Schema::table('menu_item_variants', function (Blueprint $table) {
            $table->dropColumn('hpp');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('unit_hpp');
        });

        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->dropColumn('hpp_total');
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->dropColumn(['hpp', 'qty']);
        });
    }
};
