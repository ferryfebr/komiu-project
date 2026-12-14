<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('role', 20)->default('kasir')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('pin_hash')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role', 'is_active', 'pin_hash', 'last_login_at']);
        });
    }
};
