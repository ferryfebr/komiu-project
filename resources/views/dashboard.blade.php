@extends('layouts.app')

@section('title', 'Dashboard - Komiu Project')

@section('content')
    @php
        $maxSeries = max(1, collect($series)->max('value'));
        $width = 720;
        $height = 220;
        $padX = 44;
        $padY = 26;
        $count = count($series);
        $points = [];
        foreach ($series as $i => $row) {
            $x = $count > 1 ? $padX + $i * (($width - $padX * 2) / ($count - 1)) : $width / 2;
            $y = $height - $padY - ($row['value'] / $maxSeries) * ($height - $padY * 2);
            $points[] = round($x, 1).','.round($y, 1);
        }
        $polyline = implode(' ', $points);
        $categoryMax = max(1, (int) $byCategory->max('total'));
    @endphp

    @php
        $presets = [
            'today' => 'Hari ini',
            '7d' => '7 hari',
            '1m' => '1 bulan',
            'all' => 'All',
        ];
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Dashboard</h1>
            <p class="mt-1 text-sm text-ink-soft">Ringkasan penjualan {{ $rangeLabel }}</p>
            @if ($canViewHpp)
                <a href="{{ route('hpp.index') }}" class="mt-1 inline-block text-sm font-medium text-walnut">Lihat HPP &amp; margin</a>
            @endif
        </div>
        @if ($canViewReports)
            <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2">
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($presets as $key => $label)
                        <a href="{{ route('dashboard', ['range' => $key, 'status' => $filters['status']]) }}"
                           class="h-9 rounded-full border px-3.5 text-[13px] font-medium leading-9 {{ $filters['range'] === $key ? 'border-walnut bg-walnut text-white' : 'border-caramel bg-paper text-espresso active:bg-sand' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                <div class="flex items-center gap-1.5">
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="input input-sm h-9 w-auto tnum" aria-label="Dari tanggal">
                    <span class="text-sm text-ink-soft">s/d</span>
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="input input-sm h-9 w-auto tnum" aria-label="Sampai tanggal">
                    <select name="status" class="input input-sm h-9 w-auto" aria-label="Status transaksi">
                        <option value="paid" @selected($filters['status'] === 'paid')>Lunas</option>
                        <option value="open" @selected($filters['status'] === 'open')>Open Bill</option>
                        <option value="void" @selected($filters['status'] === 'void')>Batal</option>
                        <option value="refund" @selected($filters['status'] === 'refund')>Refund</option>
                        <option value="all" @selected($filters['status'] === 'all')>Semua</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                </div>
            </form>
        @else
            <p class="rounded-full border border-caramel bg-paper px-3 py-2 text-[13px] font-medium text-ink-soft">
                Ringkasan kasir hanya menampilkan omset hari ini.
            </p>
        @endif
    </div>

    <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="card min-w-0 p-5">
            <p class="text-[13px] font-medium text-ink-soft">{{ $status === 'paid' ? 'Omset Kotor' : 'Nilai' }} {{ $statusLabel }} {{ $filters['range'] === 'today' ? 'hari ini' : $rangeLabel }}</p>
            <p class="stat-value mt-2 text-[clamp(1.25rem,1.6vw,1.875rem)] leading-tight [overflow-wrap:anywhere]">Rp{{ number_format($revenue, 0, ',', '.') }}</p>
        </div>
        @if ($canViewProfit)
            <div class="card min-w-0 p-5">
                <p class="text-[13px] font-medium text-ink-soft">Omset Bersih (jual - HPP)</p>
                <p class="stat-value mt-2 text-success text-[clamp(1.25rem,1.6vw,1.875rem)] leading-tight [overflow-wrap:anywhere]">Rp{{ number_format($netRevenue, 0, ',', '.') }}</p>
                <p class="mt-1 text-[12px] text-ink-soft">HPP Rp{{ number_format($hppTotal, 0, ',', '.') }}</p>
            </div>
        @endif
        <div class="card p-5">
            <p class="text-[13px] font-medium text-ink-soft">Jumlah order</p>
            <p class="stat-value mt-2">{{ $ordersCount }}</p>
        </div>
        @foreach ($categories as $category)
            @php $items = $categoryItems[$category->id] ?? []; @endphp
            <div class="card p-5">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[13px] font-medium text-ink-soft">{{ $category->name }} terjual</p>
                    @if (! empty($items))
                        <button type="button" data-modal-open="#category-detail-{{ $category->id }}" class="btn btn-secondary btn-sm">
                            <x-icon name="search" :size="13" /> Detail
                        </button>
                    @endif
                </div>
                <p class="stat-value mt-2">{{ (int) ($soldByCategory[$category->id] ?? 0) }}</p>
                <p class="mt-1 text-[13px] text-ink-soft">porsi {{ $filters['range'] === 'today' ? 'hari ini' : $rangeLabel }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-4 card p-5">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold text-espresso">Pemasukan per metode pembayaran</h2>
                <p class="text-[13px] text-ink-soft">{{ $status === 'open' ? 'Open bill belum memiliki pembayaran' : 'Total pembayaran lunas '.(($filters['range'] === 'today') ? 'hari ini' : $rangeLabel) }}</p>
            </div>
            <span class="badge badge-neutral">Total Rp{{ number_format(array_sum($methodTotals), 0, ',', '.') }}</span>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($methodLabels as $methodKey => $methodLabel)
                <div class="rounded-lg border border-line bg-ivory px-4 py-3">
                    <p class="text-[13px] font-medium text-ink-soft">{{ $methodLabel }}</p>
                    <p class="tnum mt-1 text-xl font-bold text-espresso">Rp{{ number_format((int) ($methodTotals[$methodKey] ?? 0), 0, ',', '.') }}</p>
                </div>
            @endforeach
        </div>
    </div>

    @foreach ($categories as $category)
        @php $items = $categoryItems[$category->id] ?? []; @endphp
        @if (! empty($items))
            <div id="category-detail-{{ $category->id }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-night/70 px-4">
                <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-espresso">{{ $category->name }} terjual</h3>
                            <p class="text-sm text-ink-soft">{{ $filters['range'] === 'today' ? 'Hari ini' : $rangeLabel }} - total {{ (int) ($soldByCategory[$category->id] ?? 0) }} porsi</p>
                        </div>
                        <button type="button" data-modal-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                    </div>
                    <div class="mt-4 max-h-[60vh] space-y-2 overflow-y-auto">
                        @foreach ($items as $item)
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-paper px-3 py-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-espresso">{{ $item['name'] }}</p>
                                    <p class="text-[12px] text-ink-soft">Rp{{ number_format($item['revenue'], 0, ',', '.') }}</p>
                                </div>
                                <span class="badge badge-neutral shrink-0">{{ $item['qty'] }} porsi</span>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" data-modal-close class="btn btn-secondary mt-4 w-full">Tutup</button>
                </div>
            </div>
        @endif
    @endforeach

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        <div class="card p-5 xl:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-espresso">Omset {{ $statusLabel }} {{ $rangeLabel }}</h2>
                    <p class="text-[13px] text-ink-soft">Nominal transaksi {{ $statusLabel }} per periode</p>
                </div>
                <span class="badge badge-neutral">Rp{{ number_format(collect($series)->sum('value'), 0, ',', '.') }}</span>
            </div>

            <div class="mt-4 overflow-hidden">
                <svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-56 w-full" role="img" aria-label="Grafik omset 7 hari">
                    @for ($g = 0; $g <= 3; $g++)
                        @php $gy = $padY + $g * (($height - $padY * 2) / 3); @endphp
                        <line x1="{{ $padX }}" y1="{{ $gy }}" x2="{{ $width - $padX }}" y2="{{ $gy }}" stroke="#D8CDEA" stroke-width="1" />
                        <text x="4" y="{{ $gy + 4 }}" font-size="10" fill="#6B5B7A">{{ number_format((int) round($maxSeries * (3 - $g) / 3 / 1000)).'k' }}</text>
                    @endfor
                    <polyline points="{{ $polyline }}" fill="none" stroke="#5B21B6" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                    @foreach ($series as $i => $row)
                        @php
                            $x = $count > 1 ? $padX + $i * (($width - $padX * 2) / ($count - 1)) : $width / 2;
                            $y = $height - $padY - ($row['value'] / $maxSeries) * ($height - $padY * 2);
                            $showLabel = $count <= 7 || $i === 0 || $i === $count - 1 || $i % (int) ceil($count / 6) === 0;
                        @endphp
                        <circle cx="{{ round($x, 1) }}" cy="{{ round($y, 1) }}" r="{{ $count > 14 ? 2.5 : 4 }}" fill="#8B5CF6" stroke="#FFFFFF" stroke-width="1.5" />
                        @if ($showLabel)
                            <text x="{{ round($x, 1) }}" y="{{ $height - 6 }}" text-anchor="middle" font-size="11" fill="#6B5B7A">{{ $row['date'] }}</text>
                        @endif
                    @endforeach
                </svg>
            </div>

            @php $manyPoints = count($series) > 14; @endphp
            <div class="mt-3 {{ $manyPoints ? 'overflow-x-auto pb-1' : '' }}">
                <div class="{{ $manyPoints ? 'flex gap-3' : 'grid gap-1.5' }} text-center text-[11px] text-ink-soft"
                     style="{{ $manyPoints ? '' : 'grid-template-columns: repeat('.max(1, count($series)).', minmax(0, 1fr))' }}">
                    @foreach ($series as $row)
                        <div class="{{ $manyPoints ? 'w-16 shrink-0' : 'min-w-0' }}">
                            <p class="tnum truncate font-medium text-espresso" title="Rp{{ number_format($row['value'], 0, ',', '.') }}">Rp{{ number_format($row['value'] / 1000, 0, ',', '.') }}k</p>
                            <p class="truncate">{{ $row['date'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-lg font-semibold text-espresso">Pendapatan per kategori</h2>
            <p class="text-[13px] text-ink-soft">{{ $filters['range'] === 'today' ? 'Hari ini' : $rangeLabel }}</p>
            <div class="mt-4 space-y-4">
                @forelse ($byCategory as $row)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-espresso">{{ $row->name }}</span>
                            <span class="tnum text-ink-soft">Rp{{ number_format($row->total, 0, ',', '.') }}</span>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-sand">
                            <div class="h-full rounded-full bg-walnut" style="width: {{ max(4, round($row->total / $categoryMax * 100)) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-soft">Belum ada transaksi pada periode ini.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="flex items-center justify-between px-5 pt-5">
                <h2 class="text-lg font-semibold text-espresso">Aktivitas terbaru</h2>
                <a href="{{ route('orders.index') }}" class="text-sm font-medium text-walnut hover:text-walnut-dark">Lihat semua</a>
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Kasir</th>
                            <th>Status</th>
                            <th class="num">Total</th>
                            <th>Waktu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentOrders as $order)
                            <tr>
                                <td class="font-medium">{{ $order->order_no }}</td>
                                <td>{{ $order->cashier?->name }}</td>
                                <td>
                                    @if ($order->status === 'paid')
                                        <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                                    @elseif ($order->status === 'void')
                                        <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                                    @else
                                        <span class="badge badge-warning"><x-icon name="clock" :size="13" /> Terbuka</span>
                                    @endif
                                </td>
                                <td class="num">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                                <td class="text-ink-soft">{{ $order->opened_at?->format('d/m H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-ink-soft">Belum ada order.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-lg font-semibold text-espresso">Antrean cetak</h2>
            <div class="mt-4 space-y-3">
                <div class="flex items-center justify-between rounded-md bg-warning-bg px-3 py-3">
                    <span class="flex items-center gap-2 text-sm text-warning"><x-icon name="clock" :size="16" /> Menunggu</span>
                    <span class="tnum text-lg font-bold text-warning">{{ $pendingJobs }}</span>
                </div>
                <div class="flex items-center justify-between rounded-md bg-danger-bg px-3 py-3">
                    <span class="flex items-center gap-2 text-sm text-danger"><x-icon name="alert" :size="16" /> Gagal</span>
                    <span class="tnum text-lg font-bold text-danger">{{ $failedJobs }}</span>
                </div>
            </div>
            <p class="mt-4 text-[13px] leading-relaxed text-ink-soft">
                Job menunggu akan diambil print agent di toko. Bila gagal, banner peringatan muncul di seluruh layar sampai ditangani.
            </p>
            @if ($canManagePrinters)
                <a href="{{ route('printers.index') }}" class="btn btn-secondary mt-4 w-full">Buka panel printer</a>
            @endif
        </div>
    </div>
@endsection
