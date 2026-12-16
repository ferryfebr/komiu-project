<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('reservations');
    }

    public function down(): void
    {
        // Modul reservasi sudah dibuang; pemulihan tabel tidak diperlukan.
    }
};
