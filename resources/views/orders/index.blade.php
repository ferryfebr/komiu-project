@extends('layouts.app')

@section('title', 'Pesanan - Komiu Project')

@section('content')
    @php
        $jobBadge = function ($job) {
            return match ($job->status) {
                'printed' => 'badge-success',
                'failed' => 'badge-danger',
                'cancelled' => 'badge-neutral',
                default => 'badge-warning',
            };
        };
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Open Bill</h1>
            <p class="mt-1 text-sm text-ink-soft">Daftar open bill yang belum dibayar dan riwayat transaksi terbaru.</p>
        </div>
        <div class="flex items-center gap-2">
            @if ($failedJobs > 0)
                <span class="badge badge-danger"><x-icon name="alert" :size="14" /> {{ $failedJobs }} cetak gagal</span>
            @endif
            <a href="{{ route('pos.index') }}" class="btn btn-primary btn-sm"><x-icon name="plus" :size="16" /> Pesanan baru</a>
        </div>
    </div>

    <h2 class="mt-6 text-base font-semibold text-espresso">Order terbuka</h2>

    <div class="mt-3 grid gap-3 xl:grid-cols-2">
        @forelse ($open as $order)
            <div class="card p-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="text-base font-semibold text-espresso">{{ $order->customer_name ?: $order->order_no }}</p>
                            <span class="badge badge-warning"><x-icon name="clock" :size="13" /> Terbuka</span>
                        </div>
                        <p class="mt-1 text-[13px] text-ink-soft">
                            {{ $order->order_no }}
                            - {{ $order->type === 'dine-in' ? 'Dine-in' : 'Takeaway' }}
                            {{ $order->table_label ? '- Meja '.$order->table_label : '' }}
                            {{ $order->queue_no ? '- Antrian '.$order->queue_no : '' }}
                            - {{ $order->opened_at->format('H:i') }}
                        </p>
                    </div>
                    <p class="tnum text-lg font-bold text-espresso">Rp{{ number_format($order->total, 0, ',', '.') }}</p>
                </div>

                <div class="mt-3 divide-y divide-line rounded-lg border border-line">
                    @foreach ($order->items as $item)
                        @php $isVoid = $item->status !== 'active'; @endphp
                        <div class="flex items-start justify-between gap-2 px-3 py-2 text-sm {{ $isVoid ? 'opacity-60' : '' }}">
                            <div class="min-w-0">
                                <p class="font-medium {{ $isVoid ? 'text-ink-soft line-through' : 'text-espresso' }}">{{ $item->qty }} x {{ $item->name_snapshot }}</p>
                                @if ($item->note)
                                    <p class="text-[12px] text-caramel">{{ $item->note }}</p>
                                @endif
                                @if ($isVoid)
                                    <span class="badge badge-danger mt-1">Dibatalkan</span>
                                @endif
                            </div>
                            <span class="tnum text-ink-soft">Rp{{ number_format($item->lineTotal(), 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($order->printJobs as $job)
                        <span class="badge {{ $jobBadge($job) }}">{{ $job->typeLabel() }}: {{ $job->statusLabel() }}</span>
                    @endforeach
                </div>

                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <a href="{{ route('pos.index', ['order' => $order->id]) }}" class="btn btn-secondary btn-sm w-full justify-center">
                        <x-icon name="pos" :size="15" /> Edit Pesanan
                    </a>
                    @php
                        $orderPreview = [
                            'order_no' => $order->order_no,
                            'opened_at' => $order->opened_at?->format('d/m/Y H:i') ?? '',
                            'type' => $order->type,
                            'label' => $order->table_label ?: $order->queue_no,
                            'customer' => $order->customer_name ?: '',
                            'cashier' => $order->cashier?->name ?: '-',
                            'subtotal' => (int) $order->subtotal,
                            'discount_amount' => (int) $order->discount_amount,
                            'discount_reason' => $order->discount_reason,
                            'total' => (int) $order->total,
                            'qty_total' => (int) $order->items->sum('qty'),
                            'lines' => $order->items->map(fn ($item) => [
                                'qty' => (int) $item->qty,
                                'name' => $item->name_snapshot,
                                'price' => (int) $item->unit_price,
                                'service_type' => $item->service_type ?: $order->type,
                                'note' => $item->note,
                                'modifiers' => $item->modifiers->map(fn ($modifier) => [
                                    'short_label' => $modifier->short_label,
                                    'price_delta' => (int) $modifier->price_delta,
                                ])->values()->all(),
                            ])->values(),
                        ];
                    @endphp
                    <form method="POST" action="{{ route('orders.pay', $order) }}">
                        @csrf
                        <script type="application/json" class="order-preview-data">@json($orderPreview)</script>
                        <input type="hidden" name="method" value="cash" data-order-pay-method>
                        <input type="hidden" name="cash_received" value="" data-order-pay-cash>
                        <button type="button" data-order-pay-open class="btn btn-secondary btn-sm w-full justify-center">
                            <x-icon name="printer" :size="15" /> Cetak Struk Kasir
                        </button>
                    </form>
                </div>

                <div class="mt-2">
                    <details class="rounded-lg border border-line bg-paper p-3">
                        <summary class="cursor-pointer text-sm font-medium text-danger">Batalkan</summary>
                        <form method="POST" action="{{ route('orders.void', $order) }}" class="mt-3 space-y-2">
                            @csrf
                            <input name="reason" type="text" class="input input-sm" placeholder="Alasan pembatalan" required minlength="3" maxlength="120">
                            <button type="submit" class="btn btn-danger btn-sm w-full">Batalkan order</button>
                        </form>
                    </details>
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-line bg-ivory px-6 py-10 text-center xl:col-span-2">
                <p class="text-sm font-medium text-espresso">Belum ada pesanan terbuka.</p>
                <a href="{{ route('pos.index') }}" class="btn btn-secondary btn-sm mt-3">Buat pesanan baru</a>
            </div>
        @endforelse
    </div>

    <h2 class="mt-7 text-base font-semibold text-espresso">Riwayat terbaru</h2>
    <div class="card mt-3 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Pelanggan</th>
                    <th>Kasir</th>
                    <th>Status</th>
                    <th class="num">Total</th>
                    <th>Waktu</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent as $order)
                    <tr>
                        <td>
                            <p class="font-medium text-espresso">{{ $order->customer_name ?: '-' }}</p>
                            <p class="text-[12px] text-ink-soft">{{ $order->order_no }}</p>
                        </td>
                        <td>{{ $order->cashier?->name }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                            @else
                                <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                            @endif
                        </td>
                        <td class="num">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                        <td class="text-ink-soft">{{ $order->opened_at?->format('d/m H:i') }}</td>
                        <td class="text-right">
                            @if ($order->status === 'paid')
                                <form method="POST" action="{{ route('orders.reprint', $order) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Cetak struk (SALINAN)">
                                        <x-icon name="printer" :size="15" /> Cetak struk
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-ink-soft">Belum ada riwayat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div id="order-pay-modal" class="fixed inset-0 z-40 hidden items-center justify-center bg-night/70 px-4">
        <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pembayaran</h3>
                    <p class="text-sm text-ink-soft">Total <span id="order-pay-total" class="tnum font-semibold text-espresso">Rp0</span></p>
                </div>
                <button type="button" data-order-pay-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>

            <div class="mt-4 grid grid-cols-4 gap-2">
                <button type="button" data-order-method="cash" class="rounded-lg border border-walnut bg-sand px-2 py-2 text-[13px] font-medium text-espresso">Tunai</button>
                <button type="button" data-order-method="qris" class="rounded-lg border border-line bg-paper px-2 py-2 text-[13px] font-medium text-espresso">QRIS</button>
                <button type="button" data-order-method="debit" class="rounded-lg border border-line bg-paper px-2 py-2 text-[13px] font-medium text-espresso">Debit</button>
                <button type="button" data-order-method="transfer" class="rounded-lg border border-line bg-paper px-2 py-2 text-[13px] font-medium text-espresso">Transfer</button>
            </div>

            <div id="order-cash-section" class="mt-4">
                <label class="label" for="order-cash-input">Uang diterima</label>
                <input id="order-cash-input" type="text" inputmode="numeric" data-rupiah class="input tnum" placeholder="0">
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <button type="button" data-order-cash="50000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">50.000</button>
                    <button type="button" data-order-cash="100000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">100.000</button>
                    <button type="button" data-order-cash="150000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">150.000</button>
                    <button type="button" data-order-cash="200000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">200.000</button>
                </div>
                <div class="mt-3 flex items-center justify-between rounded-lg bg-ivory px-3 py-2 text-sm">
                    <span class="text-ink-soft">Kembalian</span>
                    <span id="order-change-value" class="tnum font-semibold text-espresso">Rp0</span>
                </div>
            </div>

            <div id="order-qris-section" class="mt-4" hidden>
                @if ($qrisImage)
                    <div class="rounded-lg border border-line bg-paper p-3 text-center">
                        <img src="{{ $qrisImage }}" alt="Gambar QRIS" class="mx-auto max-h-64 w-auto object-contain">
                        <p class="mt-2 text-[12px] text-ink-soft">Pindai gambar QRIS untuk membayar.</p>
                    </div>
                @else
                    <p class="rounded-lg bg-ivory px-3 py-2 text-[13px] text-ink-soft">Gambar QRIS belum diatur. Unggah di halaman Pengaturan.</p>
                @endif
            </div>

            <p id="order-pay-error" class="mt-2 hidden text-sm text-danger"></p>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" data-order-pay-close class="btn btn-secondary w-full">Batal</button>
                <button id="order-pay-preview" type="button" class="btn btn-primary w-full"><x-icon name="copy" :size="16" /> Pratinjau</button>
            </div>
        </div>
    </div>

    <div id="order-receipt-modal" class="fixed inset-0 z-40 hidden items-center justify-center bg-night/70 px-4">
        <div class="w-full max-w-sm rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pratinjau struk kasir</h3>
                    <p class="text-sm text-ink-soft">Periksa dulu sebelum dicetak.</p>
                </div>
                <button type="button" data-order-preview-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>

            <div class="mt-3 max-h-[60vh] overflow-y-auto rounded-lg border border-[#d1d5db] bg-white px-3 py-4 text-[#111827]">
                <div class="mx-auto w-full max-w-[320px]">
                    <img id="order-receipt-logo" src="{{ asset('komiu-logo-print.png') }}?v={{ filemtime(public_path('komiu-logo-print.png')) }}" alt="Logo" style="max-height: 5.4912rem" class="mx-auto mb-2 hidden w-auto object-contain" />
                    <pre id="order-receipt-preview" class="mx-auto w-max max-w-full whitespace-pre font-mono text-[11px] leading-[1.35] text-[#111827]"></pre>
                    <div class="mt-2 flex items-center gap-2 text-[10px] text-gray-500">
                        <span class="h-px flex-1 border-t border-dashed border-gray-300"></span>
                        potong di sini
                        <span class="h-px flex-1 border-t border-dashed border-gray-300"></span>
                    </div>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" data-order-preview-close class="btn btn-secondary w-full">Batal</button>
                <button id="order-receipt-confirm" type="button" class="btn btn-primary w-full"><x-icon name="printer" :size="16" /> Bayar & Cetak</button>
            </div>
        </div>
    </div>

    <script id="order-outlet-data" type="application/json">@json($outlet)</script>
    @if (session('printbridge'))
        <script id="order-printbridge-data" type="application/json">@json(session('printbridge'))</script>
    @endif
@endsection
