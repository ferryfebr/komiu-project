<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DailySummary;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shift;
use App\Services\StorageGuard;
use App\Support\ExcelExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorageController extends Controller
{
    public function __construct(private readonly StorageGuard $guard) {}

    public function index(): View
    {
        $stats = $this->guard->stats();
        $usage = $this->guard->usage();

        $retention = [
            'activity' => StorageGuard::activityLimit(),
            'orders' => StorageGuard::orderLimit(),
            'shifts' => StorageGuard::shiftLimit(),
            'quota' => StorageGuard::quotaMb(),
        ];

        $qrisImage = Setting::qrisImageUrl();

        return view('storage.index', compact('stats', 'retention', 'usage', 'qrisImage'));
    }

    public function uploadQris(Request $request): RedirectResponse
    {
        $request->validate([
            'qris_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $path = $request->file('qris_image')->store('qris', 'public');
        $old = Setting::get('qris_image');

        Setting::put('qris_image', $path);

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', 'Gambar QRIS berhasil disimpan.');
    }

    public function deleteQris(): RedirectResponse
    {
        $path = Setting::get('qris_image');

        if ($path) {
            Storage::disk('public')->delete($path);
        }

        Setting::put('qris_image', null);

        return back()->with('success', 'Gambar QRIS dihapus.');
    }

    public function showQris(): StreamedResponse
    {
        $path = Setting::qrisImagePath();

        abort_if(! $path, 404);

        return Storage::disk('public')->response($path);
    }

    public function run(): RedirectResponse
    {
        $result = $this->guard->purgeHistory();
        Cache::forget('storage_stats');
        Cache::forget('storage_usage');

        return back()->with('success', sprintf(
            'Dikosongkan: %d log, %d transaksi selesai, %d riwayat shift.',
            $result['logs'],
            $result['orders'],
            $result['shifts'],
        ));
    }

    public function exportActivity(): StreamedResponse
    {
        $rows = ActivityLog::with('user')->orderBy('id')->get()->map(fn (ActivityLog $log) => [
            $log->id,
            $log->created_at?->format('Y-m-d H:i:s'),
            $log->user?->name ?? 'Sistem',
            $log->actionLabel(),
            $log->description,
            $log->ip ?? '-',
        ])->all();

        return ExcelExport::download(
            'log-aktivitas-'.now()->format('Ymd-His').'.xlsx',
            'Log Aktivitas',
            [
                ['header' => 'ID', 'width' => 8],
                ['header' => 'Waktu', 'width' => 20],
                ['header' => 'Pengguna', 'width' => 22],
                ['header' => 'Aksi', 'width' => 24],
                ['header' => 'Keterangan', 'width' => 55, 'wrap' => true],
                ['header' => 'IP', 'width' => 18],
            ],
            $rows,
        );
    }

    public function exportOrders(): StreamedResponse
    {
        $rows = Order::with(['cashier', 'payments', 'items'])
            ->whereIn('status', ['paid', 'void'])
            ->orderBy('id')
            ->get()
            ->map(fn (Order $order) => [
                $order->order_no,
                $order->opened_at?->format('Y-m-d'),
                $order->opened_at?->format('H:i'),
                $order->cashier?->name,
                $order->type,
                $order->table_label ?: $order->queue_no,
                $order->status,
                $order->payments->pluck('method')->unique()->join('+') ?: '-',
                $order->items->sum('qty'),
                $order->subtotal,
                $order->total,
            ])
            ->all();

        return ExcelExport::download(
            'transaksi-selesai-'.now()->format('Ymd-His').'.xlsx',
            'Transaksi Selesai',
            [
                ['header' => 'No Order', 'width' => 20],
                ['header' => 'Tanggal', 'width' => 12],
                ['header' => 'Jam', 'width' => 8],
                ['header' => 'Kasir', 'width' => 22],
                ['header' => 'Tipe', 'width' => 12],
                ['header' => 'Meja/Antrian', 'width' => 14],
                ['header' => 'Status', 'width' => 10],
                ['header' => 'Metode', 'width' => 14],
                ['header' => 'Jumlah Item', 'width' => 12],
                ['header' => 'Subtotal', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Total', 'width' => 16, 'format' => '#,##0'],
            ],
            $rows,
        );
    }

    public function exportSummaries(): StreamedResponse
    {
        $rows = DailySummary::orderBy('date')->get()->map(fn (DailySummary $row) => [
            $row->date,
            $row->revenue,
            $row->orders_count,
            $row->items_sold,
            $row->void_count,
        ])->all();

        return ExcelExport::download(
            'ringkasan-harian-'.now()->format('Ymd-His').'.xlsx',
            'Ringkasan Harian',
            [
                ['header' => 'Tanggal', 'width' => 14],
                ['header' => 'Pendapatan', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Jumlah Order', 'width' => 14],
                ['header' => 'Item Terjual', 'width' => 13],
                ['header' => 'Jumlah Batal', 'width' => 13],
            ],
            $rows,
        );
    }

    public function exportShifts(): StreamedResponse
    {
        $rows = Shift::with('user')->orderBy('opened_at')->get()->map(fn (Shift $shift) => [
            $shift->user?->name ?? '-',
            $shift->opened_at?->format('Y-m-d H:i'),
            $shift->closed_at?->format('Y-m-d H:i') ?? 'Masih berjalan',
            $shift->opening_cash,
            $shift->expected_cash ?? 0,
            $shift->closing_cash ?? 0,
            $shift->variance ?? 0,
        ])->all();

        return ExcelExport::download(
            'riwayat-shift-'.now()->format('Ymd-His').'.xlsx',
            'Riwayat Shift',
            [
                ['header' => 'Kasir', 'width' => 22],
                ['header' => 'Dibuka', 'width' => 18],
                ['header' => 'Ditutup', 'width' => 18],
                ['header' => 'Modal Awal', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Kas Seharusnya', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Kas Dihitung', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Selisih', 'width' => 14, 'format' => '#,##0;[Red]-#,##0'],
            ],
            $rows,
        );
    }
}
