<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            $table->string('station', 20)->default('kitchen')->after('name');
        });

        DB::table('ingredients')->whereRaw('LOWER(name) LIKE ?', ['%uht%'])->update(['station' => 'shared']);

        Schema::table('ingredient_movements', function (Blueprint $table) {
            $table->string('usage_category', 30)->nullable()->after('type');
            $table->unsignedBigInteger('reversal_of_id')->nullable()->after('reason');
            $table->index('reversal_of_id');
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('station', 20);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('note')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['station', 'status']);
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->bigInteger('qty');
            $table->unsignedBigInteger('estimated_cost')->nullable();
            $table->bigInteger('received_qty')->nullable();
            $table->unsignedBigInteger('received_cost')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->bigInteger('balance')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->string('direction', 10);
            $table->unsignedBigInteger('amount');
            $table->string('category', 40);
            $table->string('description')->nullable();
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->bigInteger('balance_after');
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['cash_account_id', 'occurred_at']);
        });

        Schema::create('cash_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reason', 160);
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejected_reason', 160)->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        DB::table('cash_accounts')->insert([
            'name' => 'Kas Harian',
            'balance' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('printers')->update(['paper_width_mm' => 58, 'chars_per_line' => 32]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_withdrawals');
        Schema::dropIfExists('cash_transactions');
        Schema::dropIfExists('cash_accounts');
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');

        Schema::table('ingredient_movements', function (Blueprint $table) {
            $table->dropIndex(['reversal_of_id']);
            $table->dropColumn(['usage_category', 'reversal_of_id']);
        });

        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropColumn('station');
        });
    }
};
