<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ExcelExport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $logs = $this->query($filters)
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        $actions = ActivityLog::query()->distinct()->orderBy('action')->pluck('action');

        $labels = [
            'login' => 'Masuk ke sistem',
            'logout' => 'Keluar dari sistem',
            'login_failed' => 'Gagal masuk',
            'order_created' => 'Buat pesanan baru',
            'order_paid' => 'Pembayaran pesanan',
            'order_void' => 'Pesanan dibatalkan',
            'order_reprint' => 'Cetak ulang struk',
            'menu_created' => 'Menu baru ditambahkan',
            'menu_updated' => 'Menu diubah',
            'menu_deleted' => 'Menu dihapus',
            'category_created' => 'Kategori baru',
            'category_updated' => 'Kategori diubah',
            'category_deleted' => 'Kategori dihapus',
            'printer_routing' => 'Pengaturan printer',
            'printer_test' => 'Uji cetak printer',
            'print_requeue' => 'Cetak ulang antrean',
            'shift_opened' => 'Buka shift',
            'shift_closed' => 'Tutup shift',
            'cashier_created' => 'Akun kasir baru',
            'cashier_updated' => 'Akun kasir diubah',
            'cashier_toggled' => 'Status akun kasir diubah',
            'cashier_deleted' => 'Akun kasir dihapus',
            'account_created' => 'Akun baru',
            'account_updated' => 'Akun diubah',
            'account_toggled' => 'Status akun diubah',
            'account_deleted' => 'Akun dihapus',
            'account_password_updated' => 'Password sendiri diubah',
            'settings_updated' => 'Pengaturan diubah',
            'modifier_group_created' => 'Kelompok pilihan baru',
            'modifier_group_updated' => 'Kelompok pilihan diubah',
            'modifier_group_deleted' => 'Kelompok pilihan dihapus',
            'modifier_option_created' => 'Pilihan tambahan baru',
            'modifier_option_updated' => 'Pilihan tambahan diubah',
            'modifier_option_deleted' => 'Pilihan tambahan dihapus',
            'modifier_effect_created' => 'Aturan bahan baru',
            'modifier_effect_deleted' => 'Aturan bahan dihapus',
            'storage_settings_updated' => 'Batas storage diubah',
            'storage_autoclean_run' => 'Auto-clean dijalankan',
        ];

        $actionOptions = $actions
            ->mapWithKeys(fn ($action) => [$action => $labels[$action] ?? ucwords(str_replace('_', ' ', $action))]);

        $users = User::query()
            ->when(! $request->user()->isSuperAdmin(), fn ($q) => $q->where('role', '!=', 'super_admin'))
            ->orderBy('name')
            ->get();

        return view('activity.index', compact('logs', 'actions', 'actionOptions', 'users', 'filters'));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $rows = $this->query($filters)
            ->reorder()
            ->orderBy('id')
            ->get()
            ->map(fn (ActivityLog $log) => [
                $log->created_at?->format('Y-m-d H:i:s'),
                $log->user?->name ?? 'Sistem',
                $log->actionLabel(),
                $log->description,
                $log->ip ?? '-',
            ])
            ->all();

        return ExcelExport::download(
            'log-aktivitas-'.now()->format('Ymd-His').'.xlsx',
            'Log Aktivitas',
            [
                ['header' => 'Waktu', 'width' => 20],
                ['header' => 'Pengguna', 'width' => 22],
                ['header' => 'Aksi', 'width' => 24],
                ['header' => 'Keterangan', 'width' => 55, 'wrap' => true],
                ['header' => 'IP', 'width' => 18],
            ],
            $rows,
        );
    }

    /**
     * @return array{action:?string, user_id:?string, from:?string, to:?string}
     */
    private function filters(Request $request): array
    {
        return [
            'action' => $request->query('action'),
            'user_id' => $request->query('user_id'),
            'from' => $request->date('from')?->format('Y-m-d'),
            'to' => $request->date('to')?->format('Y-m-d'),
        ];
    }

    private function query(array $filters)
    {
        return ActivityLog::query()
            ->with('user')
            ->when($filters['action'], fn ($q) => $q->where('action', $filters['action']))
            ->when($filters['user_id'], fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when($filters['from'], fn ($q) => $q->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when($filters['to'], fn ($q) => $q->where('created_at', '<=', $filters['to'].' 23:59:59'));
    }
}
