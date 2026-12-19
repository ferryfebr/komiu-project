@extends('layouts.app')

@section('title', 'Pesanan selesai - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Pesanan selesai</h1>
            <p class="mt-1 text-sm text-ink-soft">Rekap transaksi lunas dan batal. Bisa di-export ke Excel (.xlsx).</p>
        </div>
        <a href="{{ route('orders.export', request()->except('page')) }}" class="btn btn-primary btn-sm">
            <x-icon name="copy" :size="16" /> Export Excel
        </a>
    </div>

    <div class="card mt-4 p-4">
        <form method="GET" action="{{ route('orders.completed') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <div>
                <label class="label" for="from">Dari tanggal</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="input input-sm">
            </div>
            <div>
                <label class="label" for="to">Sampai tanggal</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="input input-sm">
            </div>
            <div>
                <label class="label" for="status">Status</label>
                <select id="status" name="status" class="input input-sm">
                    <option value="paid" @selected($filters['status'] === 'paid')>Lunas</option>
                    <option value="void" @selected($filters['status'] === 'void')>Batal</option>
                    <option value="refund" @selected($filters['status'] === 'refund')>Ada Refund</option>
                    <option value="all" @selected($filters['status'] === 'all')>Semua</option>
                </select>
            </div>
            <div>
                <label class="label" for="method">Metode bayar</label>
                <select id="method" name="method" class="input input-sm">
                    <option value="">Semua metode</option>
                    @foreach (\App\Models\Payment::methodOptions() as $value => $label)
                        <option value="{{ $value }}" @selected($filters['method'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="search">Cari nomor order</label>
                <input id="search" name="search" type="text" value="{{ $filters['search'] }}" class="input input-sm" placeholder="A-2026...">
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn btn-secondary btn-sm w-full"><x-icon name="search" :size="15" /> Terapkan</button>
            </div>
        </form>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-[13px] text-ink-soft">Jumlah transaksi</p>
            <p class="stat-value mt-1">{{ number_format($summary['count'], 0, ',', '.') }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[13px] text-ink-soft">Total nilai (net)</p>
            <p class="stat-value mt-1">Rp{{ number_format($summary['total'], 0, ',', '.') }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[13px] text-ink-soft">Total refund</p>
            <p class="stat-value mt-1 text-danger">Rp{{ number_format($summary['refund'], 0, ',', '.') }}</p>
        </div>
    </div>

    @if ($methodSummary->isNotEmpty())
        <div class="card mt-3 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-[13px] font-medium text-ink-soft">Rekap nominal per metode bayar</p>
                <p class="text-[12px] text-ink-soft">Sesuai filter yang aktif</p>
            </div>
            <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($methodSummary as $methodRow)
                    <div class="rounded-lg border border-line bg-ivory px-3 py-2">
                        <p class="text-[12px] text-ink-soft">{{ \App\Models\Payment::methodLabel($methodRow->method) }} - {{ number_format($methodRow->trx_count, 0, ',', '.') }} transaksi</p>
                        <p class="tnum mt-0.5 text-lg font-semibold text-espresso">Rp{{ number_format((int) $methodRow->total, 0, ',', '.') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Pelanggan</th>
                    <th>Tanggal</th>
                    <th>Kasir</th>
                    <th>Tipe</th>
                    <th>Meja/Antrian</th>
                    <th>Status</th>
                    <th>Bayar</th>
                    <th class="num">Total Asli</th>
                    <th class="num">Refund</th>
                    <th class="num">Net</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td>
                            <p class="font-medium text-espresso">{{ $order->customer_name ?: '-' }}</p>
                            <p class="text-[12px] text-ink-soft">{{ $order->order_no }}</p>
                        </td>
                        <td class="text-ink-soft">{{ $order->opened_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $order->cashier?->name }}</td>
                        <td class="text-ink-soft">{{ $order->type === 'dine-in' ? 'Dine-in' : 'Takeaway' }}</td>
                        <td class="tnum text-ink-soft">{{ $order->table_label ?: $order->queue_no ?: '-' }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Lunas</span>
                                @if ($order->refund_total > 0)
                                    <span class="badge badge-warning">Refund</span>
                                @endif
                            @else
                                <span class="badge badge-danger"><x-icon name="x" :size="13" /> Batal</span>
                            @endif
                        </td>
                        <td class="text-ink-soft">{{ $order->payments->pluck('method')->unique()->map(fn ($m) => \App\Models\Payment::methodLabel($m))->join(', ') ?: '-' }}</td>
                        <td class="num">Rp{{ number_format($order->original_total ?? $order->total, 0, ',', '.') }}</td>
                        <td class="num {{ $order->refund_total > 0 ? 'text-danger' : 'text-ink-soft' }}">{{ $order->refund_total > 0 ? 'Rp'.number_format($order->refund_total, 0, ',', '.') : '-' }}</td>
                        <td class="num font-semibold">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
                        <td>
                            @if ($order->status === 'paid')
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <form method="POST" action="{{ route('orders.reprint', $order) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm" title="Cetak struk (SALINAN)">
                                            <x-icon name="printer" :size="15" /> Cetak struk
                                        </button>
                                    </form>

                                    <button type="button" data-modal-open="#order-detail-{{ $order->id }}" class="btn btn-secondary btn-sm">
                                        <x-icon name="orders" :size="15" /> Detail
                                    </button>

                                    @php $activeItems = $order->items->where('status', 'active'); @endphp
                                    @if ($order->shift && $order->shift->closed_at === null && $activeItems->isNotEmpty() && (auth()->user()->hasPermission('orders.view_all') || auth()->id() === $order->cashier_id))
                                        <button type="button" data-modal-open="#order-refund-{{ $order->id }}" class="btn btn-danger btn-sm">
                                            <x-icon name="minus" :size="15" /> Edit / Refund
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="py-10 text-center text-ink-soft">Belum ada transaksi pada rentang ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $orders->links() }}
    </div>

    @foreach ($orders as $order)
        <div id="order-detail-{{ $order->id }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-night/70 px-4">
            <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
                <div class="flex items-start justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-espresso">Detail Pesanan</h3>
                        <p class="text-sm text-ink-soft">{{ $order->customer_name ?: $order->order_no }} - {{ $order->order_no }}</p>
                    </div>
                    <button type="button" data-modal-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                </div>
                <div class="mt-4 max-h-[60vh] space-y-2 overflow-y-auto">
                    @foreach ($order->items as $detailItem)
                        <div class="flex items-start justify-between gap-2 rounded-lg border border-line bg-paper px-3 py-2 text-[13px] {{ $detailItem->status !== 'active' ? 'text-ink-soft line-through' : 'text-espresso' }}">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $detailItem->qty }} x {{ $detailItem->name_snapshot }}</p>
                                @if ($detailItem->note)
                                    <p class="text-[11px] text-caramel">{{ $detailItem->note }}</p>
                                @endif
                                @if ($detailItem->status !== 'active')
                                    <p class="text-[11px] text-danger no-underline">Batal: {{ $detailItem->void_reason ?: '-' }}</p>
                                @endif
                            </div>
                            <span class="tnum shrink-0 no-underline">Rp{{ number_format($detailItem->unit_price * $detailItem->qty, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                    @if ($order->refunds->isNotEmpty())
                        <div class="rounded-lg border border-line bg-ivory p-3 text-[12px]">
                            <p class="font-semibold text-danger">Refund (kas keluar tunai):</p>
                            @foreach ($order->refunds as $refund)
                                <p class="text-ink-soft">Rp{{ number_format($refund->amount, 0, ',', '.') }} - {{ $refund->reason }}</p>
                            @endforeach
                        </div>
                    @endif
                    @if ($order->discount_amount > 0)
                        <div class="rounded-lg border border-line bg-ivory p-3 text-[12px] text-ink-soft">
                            Diskon: <span class="font-semibold text-espresso">-Rp{{ number_format($order->discount_amount, 0, ',', '.') }}</span>
                            @if ($order->discount_reason) - {{ $order->discount_reason }} @endif
                        </div>
                    @endif
                </div>
                <div class="mt-4 flex items-center justify-between rounded-lg bg-ivory px-3 py-2 text-sm">
                    <span class="text-ink-soft">Total Asli / Refund / Net</span>
                    <span class="tnum font-semibold text-espresso">Rp{{ number_format($order->original_total ?? $order->total, 0, ',', '.') }} / Rp{{ number_format($order->refund_total, 0, ',', '.') }} / Rp{{ number_format($order->total, 0, ',', '.') }}</span>
                </div>
                <button type="button" data-modal-close class="btn btn-secondary mt-4 w-full">Tutup</button>
            </div>
        </div>

        @php $activeItems = $order->items->where('status', 'active'); @endphp
        @if ($order->status === 'paid' && $order->shift && $order->shift->closed_at === null && $activeItems->isNotEmpty() && (auth()->user()->hasPermission('orders.view_all') || auth()->id() === $order->cashier_id))
            <div id="order-refund-{{ $order->id }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-night/70 px-4">
                <div class="w-full max-w-lg rounded-xl bg-paper p-5 shadow-xl">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-espresso">Edit / Refund</h3>
                            <p class="text-sm text-ink-soft">{{ $order->customer_name ?: $order->order_no }} - {{ $order->order_no }}</p>
                        </div>
                        <button type="button" data-modal-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                    </div>
                    <form method="POST" action="{{ route('orders.refund', $order) }}" class="mt-4 space-y-3">
                        @csrf
                        <p class="text-[12px] leading-relaxed text-ink-soft">Kurangi jumlah yang dipesan dengan tombol - / +. Jumlah 0 berarti item dibatalkan. Refund selalu dicatat sebagai <span class="font-semibold text-espresso">kas keluar tunai</span> yang mengurangi kas hari ini, walaupun pembayaran awal non-tunai.</p>
                        <div class="max-h-[50vh] space-y-2 overflow-y-auto">
                            @foreach ($activeItems as $item)
                                <div data-refund-row class="rounded-lg border border-line p-3 transition">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-[13px] font-semibold text-espresso">{{ $item->name_snapshot }}</p>
                                            <p class="tnum text-[12px] text-ink-soft">Rp{{ number_format($item->unit_price, 0, ',', '.') }} / porsi</p>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1">
                                            <button type="button" data-refund-minus class="flex h-9 w-9 items-center justify-center rounded-md border border-walnut/60 text-lg font-semibold text-espresso active:bg-sand" aria-label="Kurangi jumlah">-</button>
                                            <span data-refund-count class="tnum w-9 text-center text-base font-semibold text-espresso">{{ $item->qty }}</span>
                                            <button type="button" data-refund-plus class="flex h-9 w-9 items-center justify-center rounded-md border border-walnut/60 text-lg font-semibold text-espresso active:bg-sand" aria-label="Tambah jumlah">+</button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="items[{{ $loop->index }}][id]" value="{{ $item->id }}">
                                    <input type="hidden" name="items[{{ $loop->index }}][qty]" value="{{ $item->qty }}" data-refund-qty data-max="{{ $item->qty }}">
                                    <input type="text" name="items[{{ $loop->index }}][note]" value="{{ $item->note }}" maxlength="120" class="input input-sm mt-2" placeholder="Keterangan (opsional)">
                                </div>
                            @endforeach
                        </div>
                        <input type="text" name="reason" class="input input-sm" maxlength="120" placeholder="Alasan refund (wajib bila ada perubahan jumlah)">
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" data-modal-close class="btn btn-secondary w-full">Batal</button>
                            <button type="submit" class="btn btn-danger w-full">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach

    @if (session('printbridge'))
        <script id="order-printbridge-data" type="application/json">@json(session('printbridge'))</script>
    @endif
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-refund-row]').forEach((row) => {
            const qtyInput = row.querySelector('[data-refund-qty]');
            const countEl = row.querySelector('[data-refund-count]');
            const max = Number(qtyInput?.dataset.max || 0);

            const sync = () => {
                const value = Math.max(0, Math.min(max, Number(qtyInput.value) || 0));
                qtyInput.value = value;
                countEl.textContent = value;
                row.classList.toggle('border-danger', value === 0);
                row.classList.toggle('opacity-60', value === 0);
            };

            row.querySelector('[data-refund-minus]')?.addEventListener('click', () => {
                qtyInput.value = Math.max(0, (Number(qtyInput.value) || 0) - 1);
                sync();
            });

            row.querySelector('[data-refund-plus]')?.addEventListener('click', () => {
                qtyInput.value = Math.min(max, (Number(qtyInput.value) || 0) + 1);
                sync();
            });

            sync();
        });
    </script>
@endpush
