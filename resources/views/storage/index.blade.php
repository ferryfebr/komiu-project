@extends('layouts.app')

@section('title', 'Storage - Nara POS')

@section('content')
    @php
        $logPercent = min(100, round($stats['activity_logs'] / max(1, $stats['activity_limit']) * 100));
        $orderPercent = min(100, round($stats['orders'] / max(1, $stats['order_limit']) * 100));
        $shiftPercent = min(100, round($stats['shifts'] / max(1, $stats['shift_limit']) * 100));
        $usagePercent = min(100, (float) $usage['percent']);
        $toMb = fn ($bytes) => number_format($bytes / 1048576, 1, ',', '.');
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Storage &amp; auto-clean</h1>
            <p class="mt-1 text-sm text-ink-soft">Pantau kuota data dan atur batas penyimpanan agar hosting tidak penuh.</p>
        </div>
        <form method="POST" action="{{ route('storage.run') }}">
            @csrf
            <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Kosongkan SEMUA log aktivitas, transaksi selesai, dan riwayat shift? Tindakan ini permanen. Ringkasan harian tetap disimpan.')">Kosongkan log, transaksi &amp; shift</button>
        </form>
    </div>

    <div class="card mt-5 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-[13px] font-medium text-ink-soft">Pemakaian hosting</p>
            <span class="tnum text-sm font-semibold text-espresso">{{ $toMb($usage['used']) }} MB / {{ $toMb($usage['quota']) }} MB</span>
        </div>
        <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-sand">
            <div class="h-full rounded-full {{ $usagePercent >= 90 ? 'bg-danger' : ($usagePercent >= 75 ? 'bg-warning' : 'bg-walnut') }}" style="width: {{ max(1, min(100, $usagePercent)) }}%"></div>
        </div>
        <div class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-[12px] text-ink-soft">
            <span>File aplikasi: <strong class="tnum text-espresso">{{ $toMb($usage['files']) }} MB</strong></span>
            <span>Database: <strong class="tnum text-espresso">{{ $toMb($usage['database']) }} MB</strong></span>
            <span>Sisa kuota: <strong class="tnum text-espresso">{{ $toMb($usage['free']) }} MB</strong></span>
            <span>Terpakai: <strong class="tnum text-espresso">{{ number_format($usagePercent, 1, ',', '.') }}%</strong></span>
        </div>
    </div>

    <div class="mt-5 grid gap-4 sm:grid-cols-3">
        <div class="card p-5">
            <div class="flex items-center justify-between">
                <p class="text-[13px] font-medium text-ink-soft">Log aktivitas</p>
                <span class="tnum text-sm font-semibold text-espresso">{{ number_format($stats['activity_logs'], 0, ',', '.') }} / {{ number_format($stats['activity_limit'], 0, ',', '.') }}</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-sand">
                <div class="h-full rounded-full {{ $logPercent >= 90 ? 'bg-danger' : 'bg-walnut' }}" style="width: {{ max(2, $logPercent) }}%"></div>
            </div>
            <p class="mt-2 text-[12px] text-ink-soft">{{ $logPercent }}% terpakai. Data tertua otomatis dihapus saat melewati batas.</p>
        </div>

        <div class="card p-5">
            <div class="flex items-center justify-between">
                <p class="text-[13px] font-medium text-ink-soft">Transaksi selesai</p>
                <span class="tnum text-sm font-semibold text-espresso">{{ number_format($stats['orders'], 0, ',', '.') }} / {{ number_format($stats['order_limit'], 0, ',', '.') }}</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-sand">
                <div class="h-full rounded-full {{ $orderPercent >= 90 ? 'bg-danger' : 'bg-walnut' }}" style="width: {{ max(2, $orderPercent) }}%"></div>
            </div>
            <p class="mt-2 text-[12px] text-ink-soft">{{ $orderPercent }}% terpakai. Ringkasan harian tetap disimpan untuk laporan all-time.</p>
        </div>

        <div class="card p-5">
            <div class="flex items-center justify-between">
                <p class="text-[13px] font-medium text-ink-soft">Riwayat shift</p>
                <span class="tnum text-sm font-semibold text-espresso">{{ number_format($stats['shifts'], 0, ',', '.') }} / {{ number_format($stats['shift_limit'], 0, ',', '.') }}</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-sand">
                <div class="h-full rounded-full {{ $shiftPercent >= 90 ? 'bg-danger' : 'bg-walnut' }}" style="width: {{ max(2, $shiftPercent) }}%"></div>
            </div>
            <p class="mt-2 text-[12px] text-ink-soft">{{ $shiftPercent }}% terpakai. Shift lama yang tak terpakai order dipangkas.</p>
        </div>
    </div>

    <div class="card mt-4 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-espresso">Gambar QRIS</h2>
                <p class="mt-1 text-[13px] text-ink-soft">Unggah gambar QRIS yang akan muncul saat kasir memilih pembayaran QRIS.</p>
            </div>
            @if ($qrisImage)
                <form method="POST" action="{{ route('storage.qris.destroy') }}" onsubmit="return confirm('Hapus gambar QRIS?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Hapus gambar</button>
                </form>
            @endif
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-[200px_1fr] sm:items-start">
            <div class="flex min-h-[160px] items-center justify-center rounded-lg border border-dashed border-line bg-ivory p-3">
                @if ($qrisImage)
                    <img src="{{ $qrisImage }}" alt="Gambar QRIS" class="max-h-48 w-auto object-contain">
                @else
                    <p class="text-center text-[13px] text-ink-soft">Belum ada gambar QRIS.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('storage.qris') }}" enctype="multipart/form-data" class="space-y-2">
                @csrf
                <label class="label" for="qris_image">File gambar</label>
                <input id="qris_image" name="qris_image" type="file" accept="image/png,image/jpeg,image/webp" class="input" required>
                @error('qris_image')
                    <p class="text-[13px] text-danger">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn btn-primary btn-sm">Simpan gambar QRIS</button>
                <p class="text-[12px] text-ink-soft">Format PNG, JPG, atau WebP. Maksimal 2 MB. Mengunggah file baru akan mengganti gambar lama.</p>
            </form>
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <div class="card p-5">
            <h2 class="text-base font-semibold text-espresso">Batas retensi otomatis</h2>
            <p class="mt-1 text-[13px] text-ink-soft">Ditentukan sistem. Tidak perlu diubah.</p>
            <div class="mt-3 space-y-1 text-sm">
                <div class="flex items-center justify-between rounded-lg bg-ivory px-3 py-2">
                    <span class="text-ink-soft">Log aktivitas disimpan</span>
                    <span class="tnum font-semibold text-espresso">{{ number_format($retention['activity'], 0, ',', '.') }} baris</span>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-ivory px-3 py-2">
                    <span class="text-ink-soft">Transaksi selesai disimpan</span>
                    <span class="tnum font-semibold text-espresso">{{ number_format($retention['orders'], 0, ',', '.') }} baris</span>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-ivory px-3 py-2">
                    <span class="text-ink-soft">Riwayat shift disimpan</span>
                    <span class="tnum font-semibold text-espresso">{{ number_format($retention['shifts'], 0, ',', '.') }} baris</span>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-ivory px-3 py-2">
                    <span class="text-ink-soft">Kuota hosting</span>
                    <span class="tnum font-semibold text-espresso">{{ number_format($retention['quota'], 0, ',', '.') }} MB</span>
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-base font-semibold text-espresso">Export data (Excel)</h2>
            <p class="mt-1 text-[13px] text-ink-soft">Unduh cadangan sebelum atau sesudah pemangkasan.</p>
            <div class="mt-3 space-y-2">
                <a href="{{ route('storage.export.activity') }}" class="btn btn-secondary btn-sm w-full justify-center">Export Excel: log aktivitas</a>
                <a href="{{ route('storage.export.orders') }}" class="btn btn-secondary btn-sm w-full justify-center">Export Excel: transaksi selesai</a>
                <a href="{{ route('storage.export.summaries') }}" class="btn btn-secondary btn-sm w-full justify-center">Export Excel: ringkasan harian</a>
                <a href="{{ route('storage.export.shifts') }}" class="btn btn-secondary btn-sm w-full justify-center">Export Excel: riwayat shift</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-center text-[12px] text-ink-soft">
                <div class="rounded-lg bg-ivory px-2 py-2">
                    <p class="tnum text-lg font-bold text-espresso">{{ number_format($stats['print_jobs'], 0, ',', '.') }}</p>
                    <p>print job</p>
                </div>
                <div class="rounded-lg bg-ivory px-2 py-2">
                    <p class="tnum text-lg font-bold text-espresso">{{ number_format($stats['summaries'], 0, ',', '.') }}</p>
                    <p>ringkasan harian</p>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4 rounded-lg border border-line bg-ivory p-4 text-[13px] text-ink-soft">
        <p class="font-medium text-espresso">Cara kerja</p>
        <ul class="mt-2 space-y-1">
            <li>Tombol <span class="font-medium">Kosongkan log, transaksi &amp; shift</span> menghapus SELURUH log aktivitas, transaksi selesai (lunas/batal), dan riwayat shift tertutup.</li>
            <li>Order yang masih terbuka tidak ikut dihapus.</li>
            <li>Auto-clean terjadwal tiap jam tetap menjaga batas retensi otomatis.</li>
            <li>Payload cetak dikosongkan setelah status <span class="font-medium">printed</span> untuk menghemat storage.</li>
            <li>Ringkasan harian &amp; dashboard all-time tidak ikut dihapus.</li>
        </ul>
    </div>
@endsection