<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->timestamp('last_paid_at')->nullable()->after('sealed');
            $table->unsignedBigInteger('last_paid_order_id')->nullable()->after('last_paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('daily_summaries', function (Blueprint $table) {
            $table->dropColumn(['last_paid_at', 'last_paid_order_id']);
        });
    }
};
