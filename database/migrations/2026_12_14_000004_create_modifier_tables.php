<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('selection', 10)->default('single');
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('max_select')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifier_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('modifier_groups')->cascadeOnDelete();
            $table->string('name');
            $table->string('short_label');
            $table->bigInteger('price_delta')->default(0);
            $table->boolean('is_default')->default(false);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifier_option_effects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_id')->constrained('modifier_options')->cascadeOnDelete();
            $table->string('mode', 10);
            $table->string('target_tag')->nullable();
            $table->foreignId('target_ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
            $table->bigInteger('value');
            $table->timestamps();
        });

        Schema::create('menu_item_modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('modifier_groups')->cascadeOnDelete();
            $table->json('variant_ids')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['menu_item_id', 'group_id']);
        });

        Schema::create('order_item_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained('modifier_options')->nullOnDelete();
            $table->string('group_name');
            $table->string('option_name');
            $table->string('short_label');
            $table->bigInteger('price_delta')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_modifiers');
        Schema::dropIfExists('menu_item_modifier_groups');
        Schema::dropIfExists('modifier_option_effects');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
    }
};
