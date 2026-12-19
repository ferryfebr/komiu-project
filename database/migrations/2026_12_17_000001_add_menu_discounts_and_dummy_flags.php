<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->unique()->constrained('menu_items')->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedInteger('value');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('is_dummy')->default(false)->after('image_path');
        });

        Schema::table('ingredients', function (Blueprint $table) {
            $table->boolean('is_dummy')->default(false)->after('station');
        });
    }

    public function down(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropColumn('is_dummy');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('is_dummy');
        });

        Schema::dropIfExists('menu_discounts');
    }
};
