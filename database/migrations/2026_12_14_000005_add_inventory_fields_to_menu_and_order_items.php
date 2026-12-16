<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('hpp_source', 10)->default('manual')->after('hpp');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->json('consumption')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('consumption');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('hpp_source');
        });
    }
};
