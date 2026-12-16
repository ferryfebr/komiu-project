@extends('layouts.app')

@section('title', 'Kasir - Komiu Project')

@section('content')
    <div class="grid gap-4 pb-20 lg:grid-cols-[minmax(0,1fr)_380px] lg:pb-0">
        <section class="min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="font-display text-[28px] font-semibold text-espresso">Kasir</h1>
                    <p class="mt-1 text-sm text-ink-soft">Pilih menu, buat open bill, atau langsung bayar.</p>
                </div>
                @if ($shift)
                    <span class="badge badge-success"><x-icon name="check" :size="14" /> Shift aktif sejak {{ $shift->opened_at->format('H:i') }}</span>
                @else
                    <a href="{{ route('shift.index') }}" class="badge badge-warning"><x-icon name="alert" :size="14" /> Buka shift dulu</a>
                @endif
            </div>

            <div id="active-order-banner" class="mt-3 hidden rounded-lg border border-walnut/30 bg-sand/50 px-4 py-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-espresso">Edit pesanan <span id="active-order-no"></span></p>
                        <p class="mt-0.5 text-[13px] text-ink-soft">
                            <span id="active-order-meta"></span>
                            <span class="mx-1">·</span>
                            Total saat ini <span id="active-order-total" class="tnum font-semibold text-espresso"></span>
                        </p>
                    </div>
                    <a href="{{ route('orders.index') }}" class="btn btn-secondary btn-sm">Kembali ke Pesanan</a>
                </div>
            </div>

            @if (! $shift)
                <div class="mt-3 rounded-lg border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
                    Kamu belum membuka shift. Pesanan tidak bisa disimpan sampai shift dibuka.
                    <a href="{{ route('shift.index') }}" class="font-semibold underline">Buka shift</a>.
                </div>
            @endif

            <div class="mt-4 flex flex-wrap gap-2" id="category-chips">
                <button type="button" data-cat="all" class="h-9 rounded-full border border-walnut bg-walnut px-4 text-[13px] font-medium text-white">Semua</button>
                @foreach ($categories as $category)
                    <button type="button" data-cat="{{ $category->id }}" class="h-9 rounded-full border border-caramel bg-white px-4 text-[13px] font-medium text-espresso">{{ $category->name }}</button>
                @endforeach
            </div>

            <div class="relative mt-3">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-soft"><x-icon name="search" :size="18" /></span>
                <input id="menu-search" type="text" class="input pl-10" placeholder="Cari menu...">
            </div>

            <div id="menu-grid" class="mt-4 grid gap-3"></div>
            <div id="menu-empty" hidden class="mt-8 rounded-lg border border-dashed border-line bg-ivory px-6 py-10 text-center text-sm text-ink-soft">
                Menu tidak ditemukan. Coba kata kunci lain.
            </div>
        </section>

        <aside id="cart-panel" class="cart-sheet card-ivory flex flex-col lg:sticky lg:top-4 lg:h-[calc(100vh-3rem)] lg:p-4">
            <button type="button" id="cart-toggle" class="flex h-[60px] w-full shrink-0 items-center justify-between gap-2 border-b border-line px-4 text-left lg:hidden" aria-expanded="false" aria-controls="cart-body">
                <span class="flex items-center gap-2">
                    <span id="cart-title-mobile" class="text-base font-semibold text-espresso">Pesanan baru</span>
                    <span id="cart-count-mobile" class="badge badge-neutral">0 item</span>
                </span>
                <span class="flex items-center gap-2">
                    <span id="cart-total-mobile" class="tnum text-sm font-semibold text-espresso">Rp0</span>
                    <svg id="cart-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-ink-soft transition-transform"><path d="M18 15l-6-6-6 6"/></svg>
                </span>
            </button>

            <div id="cart-body" class="min-h-0 flex-1 overflow-y-auto px-4 pb-4 pt-3 lg:flex lg:flex-col lg:overflow-visible lg:px-0 lg:pb-0 lg:pt-0">
                <div class="hidden items-center justify-between lg:flex">
                    <h2 id="cart-title" class="text-base font-semibold text-espresso">Pesanan baru</h2>
                    <span id="cart-count" class="badge badge-neutral">0 item</span>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div>
                        <label class="label" for="order-type">Jenis</label>
                        <select id="order-type" class="input input-sm">
                            <option value="dine-in">Dine-in</option>
                            <option value="takeaway">Takeaway</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="order-label" id="order-label-text">Nomor meja</label>
                        <input id="order-label" type="text" class="input input-sm tnum" placeholder="Contoh: 12">
                    </div>
                </div>

                <div class="mt-2">
                    <label class="label" for="customer-name">Nama pelanggan</label>
                    <input id="customer-name" type="text" class="input input-sm" placeholder="Contoh: Budi" maxlength="60" required>
                </div>

                <div class="mt-3 min-h-0 flex-1 space-y-2.5 overflow-y-auto pr-1" id="cart-items"></div>

                <div id="cart-empty" class="flex flex-1 flex-col items-center justify-center py-10 text-center">
                    <span class="text-ink-soft"><x-icon name="pos" :size="34" /></span>
                    <p class="mt-2 text-sm font-medium text-espresso">Belum ada item</p>
                    <p class="mt-1 max-w-[220px] text-[13px] text-ink-soft">Ketuk menu di kiri untuk menambah ke pesanan.</p>
                </div>

                <div class="mt-3 space-y-1 border-t border-line pt-3 text-sm">
                    <div class="flex items-center justify-between text-ink-soft">
                        <span>Subtotal</span>
                        <span id="cart-subtotal" class="tnum">Rp0</span>
                    </div>
                    <div class="flex items-center justify-between text-base font-bold text-espresso">
                        <span>Total</span>
                        <span id="cart-total" class="tnum">Rp0</span>
                    </div>
                </div>

                <div class="mt-3 space-y-2">
                    <button id="pay-btn" type="button" class="btn btn-primary w-full" disabled>
                        <x-icon name="wallet" :size="18" /> Bayar
                    </button>
                    <button id="save-btn" type="button" class="btn btn-secondary w-full" disabled>Open Bill</button>
                    <button id="repeat-btn" type="button" class="btn btn-ghost w-full" disabled>Ulangi item terakhir</button>
                </div>
            </div>
        </aside>
    </div>

    <div id="variant-modal" data-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-espresso/40 px-4">
        <div class="flex max-h-[85vh] w-full max-w-2xl flex-col rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex shrink-0 items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pilih varian &amp; tambahan</h3>
                    <p id="variant-title" class="text-sm text-ink-soft"></p>
                </div>
                <button type="button" data-close class="text-ink-soft active:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>
            <div id="variant-options" class="mt-4 min-h-0 flex-1 overflow-y-auto pr-1"></div>
        </div>
    </div>

    <div id="pay-modal" data-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-espresso/40 px-4">
        <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-semibold text-espresso">Pembayaran</h3>
                    <p class="text-sm text-ink-soft">Total <span id="pay-total" class="tnum font-semibold text-espresso">Rp0</span></p>
                </div>
                <button type="button" data-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>

            <div class="mt-4 grid grid-cols-4 gap-2">
                <button type="button" data-method="cash" class="rounded-lg border border-walnut bg-sand px-2 py-2 text-[13px] font-medium text-espresso">Tunai</button>
                <button type="button" data-method="qris" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">QRIS</button>
                <button type="button" data-method="card" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">Kartu</button>
                <button type="button" data-method="transfer" class="rounded-lg border border-line bg-white px-2 py-2 text-[13px] font-medium text-espresso">Transfer</button>
            </div>

            <div id="cash-section" class="mt-4">
                <label class="label" for="cash-input">Uang diterima</label>
                <input id="cash-input" type="text" inputmode="numeric" data-rupiah class="input tnum" placeholder="0">
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <button type="button" data-cash="50000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">50.000</button>
                    <button type="button" data-cash="100000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">100.000</button>
                    <button type="button" data-cash="150000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">150.000</button>
                    <button type="button" data-cash="200000" class="rounded-md border border-walnut/60 px-2.5 py-1 text-[12px] text-espresso active:bg-sand">200.000</button>
                </div>
                <div class="mt-3 flex items-center justify-between rounded-lg bg-ivory px-3 py-2 text-sm">
                    <span class="text-ink-soft">Kembalian</span>
                    <span id="change-value" class="tnum font-semibold text-espresso">Rp0</span>
                </div>
            </div>

            <div id="qris-section" class="mt-4" hidden>
                @if ($qrisImage)
                    <div class="rounded-lg border border-line bg-white p-3 text-center">
                        <img src="{{ $qrisImage }}" alt="Gambar QRIS" class="mx-auto max-h-64 w-auto object-contain">
                        <p class="mt-2 text-[12px] text-ink-soft">Pindai gambar QRIS untuk membayar.</p>
                    </div>
                @else
                    <p class="rounded-lg bg-ivory px-3 py-2 text-[13px] text-ink-soft">Gambar QRIS belum diatur. Unggah di halaman Pengaturan.</p>
                @endif
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button id="pay-preview" type="button" class="btn btn-secondary w-full"><x-icon name="copy" :size="16" /> Pratinjau</button>
                <button id="pay-confirm" type="button" class="btn btn-primary w-full">Konfirmasi bayar</button>
            </div>
        </div>
    </div>

    <div id="receipt-modal" data-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-espresso/40 px-4">
        <div class="w-full max-w-sm rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 id="preview-title" class="text-base font-semibold text-espresso">Pratinjau struk</h3>
                    <p class="text-sm text-ink-soft">Periksa dulu sebelum dicetak.</p>
                </div>
                <button type="button" data-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-1.5">
                <button type="button" data-preview-tab="receipt" class="h-9 rounded-lg border border-walnut bg-walnut text-[13px] font-medium text-white">Struk Kasir</button>
                <button type="button" data-preview-tab="kitchen" class="h-9 rounded-lg border border-line bg-white text-[13px] font-medium text-espresso">Tiket Dapur</button>
            </div>

            <div class="mt-3 max-h-[60vh] overflow-y-auto rounded-lg border border-dashed border-line bg-white px-3 py-4">
                <div class="mx-auto w-full max-w-[320px]">
                    <img id="receipt-logo" src="{{ asset('komiu-logo-print.png') }}?v={{ filemtime(public_path('komiu-logo-print.png')) }}" alt="Logo" style="max-height: 5.4912rem" class="mx-auto mb-2 hidden w-auto object-contain" />
                    <pre id="receipt-preview" class="mx-auto w-max max-w-full whitespace-pre font-mono text-[11px] leading-[1.35] text-espresso"></pre>
                    <div id="receipt-cut" class="mt-2 flex items-center gap-2 text-[10px] text-ink-soft/70">
                        <span class="h-px flex-1 border-t border-dashed border-line"></span>
                        potong di sini
                        <span class="h-px flex-1 border-t border-dashed border-line"></span>
                    </div>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" data-close class="btn btn-secondary w-full">Batal</button>
                <button id="receipt-confirm" type="button" class="btn btn-primary w-full"><x-icon name="printer" :size="16" /> Cetak Struk</button>
            </div>
        </div>
    </div>

    <script id="pos-menu-data" type="application/json">@json($menu)</script>
    <script id="pos-outlet-data" type="application/json">@json($outlet)</script>
    <script id="pos-active-order-data" type="application/json">@json($activeOrder)</script>
@endsection

@push('scripts')
    @vite('resources/js/pos.js')
@endpush
