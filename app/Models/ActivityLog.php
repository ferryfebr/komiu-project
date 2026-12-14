<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'description',
        'subject_type',
        'subject_id',
        'meta',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'subject_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'login' => 'Masuk',
            'logout' => 'Keluar',
            'login_failed' => 'Login gagal',
            'order_created' => 'Buat pesanan',
            'order_paid' => 'Pembayaran',
            'order_void' => 'Pembatalan',
            'order_reprint' => 'Cetak ulang',
            'menu_created' => 'Menu baru',
            'menu_updated' => 'Ubah menu',
            'menu_deleted' => 'Hapus menu',
            'category_created' => 'Kategori baru',
            'category_updated' => 'Ubah kategori',
            'category_deleted' => 'Hapus kategori',
            'printer_routing' => 'Routing printer',
            'printer_test' => 'Test print',
            'shift_opened' => 'Buka shift',
            'shift_closed' => 'Tutup shift',
            'cashier_created' => 'Akun kasir baru',
            'cashier_updated' => 'Akun kasir diubah',
            'cashier_toggled' => 'Status akun kasir',
            'cashier_deleted' => 'Akun kasir dihapus',
            'owner_account_updated' => 'Akun owner diubah',
            'storage_settings_updated' => 'Batas storage diubah',
            'storage_autoclean_run' => 'Auto-clean dijalankan',
            'reservation_created' => 'Reservasi baru',
            'reservation_updated' => 'Ubah reservasi',
            'reservation_deleted' => 'Hapus reservasi',
            default => $this->action,
        };
    }

    public function tone(): string
    {
        return match ($this->action) {
            'login_failed', 'order_void', 'menu_deleted', 'reservation_deleted', 'category_deleted', 'cashier_deleted' => 'danger',
            'order_paid', 'login', 'shift_closed', 'reservation_created' => 'success',
            default => 'neutral',
        };
    }
}
