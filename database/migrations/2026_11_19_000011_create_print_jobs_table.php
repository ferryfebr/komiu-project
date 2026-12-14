<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('printer_id')->constrained('printers')->restrictOnDelete();
            $table->string('type', 30);
            $table->unsignedInteger('batch_no')->default(1);
            $table->longText('payload')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('claimed_by')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->string('last_error')->nullable();
            $table->boolean('is_reprint')->default(false);
            $table->unsignedBigInteger('reprint_of_id')->nullable();
            $table->string('dedupe_key')->unique();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['printer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
    }
};
