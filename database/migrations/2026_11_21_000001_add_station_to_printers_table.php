<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->string('station', 20)->default('kitchen')->after('location');
            $table->boolean('is_cashier_bluetooth')->default(false)->after('is_backup');
        });
    }

    public function down(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->dropColumn(['station', 'is_cashier_bluetooth']);
        });
    }
};
