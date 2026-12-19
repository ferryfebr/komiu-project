@extends('layouts.app')

@section('title', 'Belanja Bahan - Komiu Project')

@section('content')
    @php
        $canApprove = auth()->user()->hasPermission('purchase.approve');
        $tabs = ['' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'received' => 'Diterima', 'rejected' => 'Ditolak'];
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[12px] font-semibold uppercase tracking-[0.2em] text-caramel">Keuangan &amp; Stok</p>
            <h1 class="mt-1 font-display text-[28px] font-semibold text-espresso">Belanja Bahan</h1>
            <p class="mt-1 text-sm text-ink-soft">Setujui pengajuan belanja kitchen/bar lalu catat penerimaan barang. Belanja tidak mengurangi saldo kas.</p>
        </div>
        @if ($pendingCount > 0)
            <span class="badge badge-warning"><x-icon name="clock" :size="13" /> {{ $pendingCount }} menunggu persetujuan</span>
        @else
            <span class="badge badge-success"><x-icon name="check" :size="13" /> Tidak ada antrean</span>
        @endif
    </div>

    <div class="mt-4 flex flex-wrap gap-2">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('purchase.index', array_filter(['status' => $key])) }}"
               class="badge {{ $status === ($key ?: null) ? 'bg-walnut text-white' : 'badge-neutral' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">{{ $errors->first() }}</div>
    @endif

    <div class="mt-4 space-y-3">
        @forelse ($requests as $purchase)
            <div class="card p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-semibold text-espresso">Belanja #{{ $purchase->id }}</h2>
                            <span class="badge {{ $purchase->station === 'bar' ? 'badge-warning' : 'badge-neutral' }}">{{ $purchase->stationLabel() }}</span>
                            <span class="badge {{ $purchase->status === 'pending' ? 'badge-warning' : ($purchase->status === 'approved' ? 'badge-success' : ($purchase->status === 'rejected' ? 'badge-danger' : 'badge-neutral')) }}">{{ $purchase->statusLabel() }}</span>
                        </div>
                        <p class="mt-1 text-[13px] text-ink-soft">
                            Diajukan {{ $purchase->requester?->name ?? '-' }} - {{ $purchase->created_at?->format('d/m/Y H:i') }}
                            @if ($purchase->approver) - Disetujui {{ $purchase->approver->name }} ({{ $purchase->approved_at?->format('d/m H:i') }}) @endif
                            @if ($purchase->receiver) - Diterima {{ $purchase->receiver->name }} ({{ $purchase->received_at?->format('d/m H:i') }}) @endif
                        </p>
                        @if ($purchase->note)
                            <p class="mt-1 text-[13px] text-ink-soft">Catatan: {{ $purchase->note }}</p>
                        @endif
                        @if ($purchase->status === 'rejected' && $purchase->rejected_reason)
                            <p class="mt-1 text-[13px] text-danger">Alasan ditolak: {{ $purchase->rejected_reason }}</p>
                        @endif
                    </div>
                    <p class="tnum text-sm font-semibold text-espresso">Estimasi Rp{{ number_format($purchase->estimatedTotal(), 0, ',', '.') }}</p>
                </div>

                <div class="mt-3 overflow-x-auto rounded-lg border border-line">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th class="num">Qty</th>
                                <th class="num">Estimasi</th>
                                <th class="num">Diterima</th>
                                <th class="num">Harga Aktual</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchase->items as $item)
                                <tr>
                                    <td class="font-medium text-espresso">{{ $item->ingredient?->name ?? '-' }}</td>
                                    <td class="num">{{ number_format($item->qty, 0, ',', '.') }} {{ $item->ingredient?->base_unit }}</td>
                                    <td class="num text-ink-soft">{{ $item->estimated_cost ? 'Rp'.number_format($item->estimated_cost, 0, ',', '.') : '-' }}</td>
                                    <td class="num">{{ $item->received_qty !== null ? number_format($item->received_qty, 0, ',', '.').' '.$item->ingredient?->base_unit : '-' }}</td>
                                    <td class="num">{{ $item->received_cost !== null ? 'Rp'.number_format($item->received_cost, 0, ',', '.') : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($purchase->status === 'pending' && $canApprove)
                    <div class="mt-3 grid gap-3 lg:grid-cols-2">
                        <form method="POST" action="{{ route('purchase.approve', $purchase) }}" onsubmit="return confirm('Setujui pengajuan belanja ini?')">
                            @csrf
                            <button type="submit" class="btn btn-primary w-full"><x-icon name="check" :size="17" /> Setujui pengajuan</button>
                        </form>
                        <details class="rounded-lg border border-line bg-ivory p-2">
                            <summary class="cursor-pointer px-1 text-sm font-medium text-danger">Tolak pengajuan</summary>
                            <form method="POST" action="{{ route('purchase.reject', $purchase) }}" class="mt-2 space-y-2">
                                @csrf
                                <input name="rejected_reason" class="input input-sm" placeholder="Alasan penolakan" required minlength="3" maxlength="160">
                                <button type="submit" class="btn btn-danger btn-sm w-full">Kirim penolakan</button>
                            </form>
                        </details>
                    </div>
                @elseif ($purchase->status === 'pending')
                    <p class="mt-3 rounded-lg bg-warning-bg px-3 py-2 text-[13px] text-warning">Menunggu persetujuan owner sebelum barang boleh dibeli.</p>
                @endif

                @if ($purchase->status === 'approved')
                    <form method="POST" action="{{ route('purchase.receive', $purchase) }}" class="mt-3 space-y-2 rounded-lg border border-walnut/40 bg-ivory p-3">
                        @csrf
                        <p class="text-[13px] font-semibold text-espresso">Catat penerimaan barang (qty aktual &amp; total harga aktual)</p>
                        @foreach ($purchase->items as $item)
                            <div class="grid items-center gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_10rem]">
                                <span class="text-[13px] text-espresso">{{ $item->ingredient?->name }} <span class="text-ink-soft">({{ $item->ingredient?->base_unit }})</span></span>
                                <input name="items[{{ $item->id }}][received_qty]" type="number" min="0" value="{{ $item->qty }}" class="input input-sm tnum" aria-label="Qty diterima">
                                <input name="items[{{ $item->id }}][received_cost]" type="text" inputmode="numeric" data-rupiah value="{{ $item->estimated_cost }}" class="input input-sm tnum" placeholder="Total harga Rp" aria-label="Total harga aktual">
                            </div>
                        @endforeach
                        <button type="submit" class="btn btn-primary w-full">Simpan penerimaan barang</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="card p-8 text-center text-sm text-ink-soft">Belum ada pengajuan belanja pada filter ini.</div>
        @endforelse
    </div>
@endsection
