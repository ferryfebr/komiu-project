<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('ip', 45);
            $table->unsignedInteger('port')->default(9100);
            $table->unsignedInteger('paper_width_mm')->default(80);
            $table->unsignedInteger('chars_per_line')->default(48);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_backup')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
    }
};
