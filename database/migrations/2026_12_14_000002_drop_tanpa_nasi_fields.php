<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['price_tanpa_nasi', 'hpp_tanpa_nasi']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('portion');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->unsignedBigInteger('price_tanpa_nasi')->nullable();
            $table->unsignedBigInteger('hpp_tanpa_nasi')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('portion', 30)->nullable()->after('note');
        });
    }
};
