@extends('layouts.app')

@section('title', 'Inventaris '.ucfirst($station).' - Komiu Project')

@section('content')
    @php
        $stationTitle = $station === 'bar' ? 'Bar' : 'Kitchen';
        $lowCount = collect($ingredients)->filter(fn ($item) => $item->isBelowMinimum())->count();
        $todayUseTotal = array_sum($usedToday);
        $pendingPurchases = $purchases->where('status', 'pending')->count();
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[12px] font-semibold uppercase tracking-[0.2em] text-caramel">Inventaris</p>
            <h1 class="mt-1 font-display text-[28px] font-semibold text-espresso">{{ $stationTitle }}</h1>
            <p class="mt-1 text-sm text-ink-soft">Kelola bahan, catat pemakaian, dan ajukan belanja untuk station {{ $stationTitle }}.</p>
        </div>
        <span class="badge badge-neutral">{{ auth()->user()->name }} - {{ auth()->user()->role?->label() }}</span>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-4">
            <p class="text-[12px] font-medium text-ink-soft">Jumlah bahan</p>
            <p class="stat-value mt-1">{{ $ingredients->count() }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[12px] font-medium text-ink-soft">Stok di bawah minimum</p>
            <p class="stat-value mt-1 {{ $lowCount > 0 ? 'text-danger' : 'text-success' }}">{{ $lowCount }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[12px] font-medium text-ink-soft">Terpakai hari ini</p>
            <p class="stat-value mt-1">{{ number_format($todayUseTotal, 0, ',', '.') }}</p>
        </div>
        <div class="card p-4">
            <p class="text-[12px] font-medium text-ink-soft">Belanja menunggu approve</p>
            <p class="stat-value mt-1 {{ $pendingPurchases > 0 ? 'text-warning' : '' }}">{{ $pendingPurchases }}</p>
        </div>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
                    <div>
                        <h2 class="text-base font-semibold text-espresso">Daftar bahan {{ $stationTitle }}</h2>
                        <p class="text-[12px] text-ink-soft">Satuan gram (g) / mililiter (ml). Es batu: 1 pack = 5.000 g.</p>
                    </div>
                    <details class="relative">
                        <summary class="btn btn-primary btn-sm cursor-pointer"><x-icon name="plus" :size="15" /> Bahan baru</summary>
                        <form method="POST" action="{{ route('inventory.ingredients.store') }}" class="mt-2 w-[min(92vw,22rem)] space-y-2 rounded-xl border border-line bg-ivory p-3 shadow-xl">
                            @csrf
                            <input name="name" class="input input-sm" placeholder="Nama bahan" required maxlength="80" value="{{ old('name') }}">
                            <div class="grid grid-cols-2 gap-2">
                                <select name="base_unit" class="input input-sm" required>
                                    <option value="g">gram (g)</option>
                                    <option value="ml">mililiter (ml)</option>
                                </select>
                                <input name="pack_size" type="number" min="1" class="input input-sm tnum" placeholder="Isi per kemasan" required value="{{ old('pack_size', 1000) }}">
                                <input name="pack_label" class="input input-sm" placeholder="Label kemasan (mis. pack)" maxlength="40" value="{{ old('pack_label') }}">
                                <input name="min_stock" type="number" min="0" class="input input-sm tnum" placeholder="Stok minimum" value="{{ old('min_stock', 0) }}">
                            </div>
                            <input name="modifier_tag" class="input input-sm" placeholder="Penanda (opsional, mis. susu)" maxlength="30" value="{{ old('modifier_tag') }}">
                            <button type="submit" class="btn btn-primary btn-sm w-full">Simpan bahan</button>
                        </form>
                    </details>
                </div>

                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th class="num">Stok</th>
                                <th class="num">Min.</th>
                                <th class="num">Terpakai hari ini</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($ingredients as $ingredient)
                                @php $used = (int) ($usedToday[$ingredient->id] ?? 0); @endphp
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <p class="font-medium text-espresso">{{ $ingredient->name }} @if ($ingredient->is_dummy)<span class="badge badge-warning ml-1">Dummy</span>@endif</p>
                                            @if ($ingredient->isShared())
                                                <span class="badge badge-warning">Shared</span>
                                            @endif
                                        </div>
                                        <p class="text-[12px] text-ink-soft">
                                            {{ $ingredient->base_unit }}
                                            @if ($ingredient->pack_label)
                                                - {{ $ingredient->pack_label }} = {{ number_format($ingredient->pack_size, 0, ',', '.') }} {{ $ingredient->base_unit }}
                                            @endif
                                        </p>
                                    </td>
                                    <td class="num">
                                        <p class="font-semibold {{ $ingredient->isBelowMinimum() ? 'text-danger' : 'text-espresso' }}">{{ number_format($ingredient->stock_qty, 0, ',', '.') }} {{ $ingredient->base_unit }}</p>
                                        @if ($ingredient->pack_label)
                                            <p class="text-[11px] text-ink-soft">~ {{ $ingredient->packEquivalent($ingredient->stock_qty) }}</p>
                                        @endif
                                    </td>
                                    <td class="num text-ink-soft">{{ number_format($ingredient->min_stock, 0, ',', '.') }}</td>
                                    <td class="num">{{ number_format($used, 0, ',', '.') }} {{ $ingredient->base_unit }}</td>
                                    <td>
                                        @if ($ingredient->isBelowMinimum())
                                            <span class="badge badge-danger"><x-icon name="alert" :size="13" /> Rendah</span>
                                        @elseif ($ingredient->is_active)
                                            <span class="badge badge-success"><x-icon name="check" :size="13" /> Aman</span>
                                        @else
                                            <span class="badge badge-neutral">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @if (! $ingredient->isShared())
                                            <details class="inline-block text-left align-top">
                                                <summary class="btn btn-secondary btn-sm cursor-pointer">Edit</summary>
                                                <form method="POST" action="{{ route('inventory.ingredients.update', $ingredient) }}" class="mt-2 w-72 space-y-2 rounded-xl border border-line bg-ivory p-3 shadow-xl">
                                                    @csrf
                                                    @method('PUT')
                                                    <input name="name" value="{{ $ingredient->name }}" class="input input-sm" required maxlength="80">
                                                    <div class="grid grid-cols-2 gap-2">
                                                        <select name="base_unit" class="input input-sm">
                                                            <option value="g" @selected($ingredient->base_unit === 'g')>gram (g)</option>
                                                            <option value="ml" @selected($ingredient->base_unit === 'ml')>mililiter (ml)</option>
                                                        </select>
                                                        <input name="pack_size" type="number" min="1" value="{{ $ingredient->pack_size }}" class="input input-sm tnum" required>
                                                        <input name="pack_label" value="{{ $ingredient->pack_label }}" class="input input-sm" placeholder="Label kemasan" maxlength="40">
                                                        <input name="min_stock" type="number" min="0" value="{{ $ingredient->min_stock }}" class="input input-sm tnum" placeholder="Stok minimum">
                                                    </div>
                                                    <input name="modifier_tag" value="{{ $ingredient->modifier_tag }}" class="input input-sm" placeholder="Penanda bahan" maxlength="30">
                                                    <input type="hidden" name="is_active" value="0">
                                                    <label class="flex items-center gap-2 text-sm text-espresso">
                                                        <input type="checkbox" name="is_active" value="1" @checked($ingredient->is_active) class="h-4 w-4 rounded border-walnut"> Aktif
                                                    </label>
                                                    <button type="submit" class="btn btn-primary btn-sm w-full">Simpan perubahan</button>
                                                </form>
                                            </details>
                                        @else
                                            <span class="text-[12px] text-ink-soft">Dikelola owner</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-8 text-center text-ink-soft">Belum ada bahan untuk {{ $stationTitle }}. Tambahkan bahan baru di kanan atas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Ajukan belanja bahan</h2>
                <p class="text-[13px] text-ink-soft">Owner harus menyetujui sebelum barang dibeli. Belanja tidak mengurangi saldo kas.</p>
                <form method="POST" action="{{ route('purchase.store') }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="station" value="{{ $station }}">
                    <div id="purchase-rows" class="space-y-2">
                        <div data-purchase-row class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_7rem_9rem_2.25rem]">
                            <select name="items[0][ingredient_id]" class="input input-sm" required>
                                <option value="">Pilih bahan</option>
                                @foreach ($ingredients as $ingredient)
                                    <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }}){{ $ingredient->isShared() ? ' - Shared' : '' }}</option>
                                @endforeach
                            </select>
                            <input name="items[0][qty]" type="number" min="1" class="input input-sm tnum" placeholder="Qty" required>
                            <input name="items[0][estimated_cost]" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Estimasi Rp">
                            <button type="button" data-remove-purchase class="btn btn-danger btn-sm px-0" aria-label="Hapus baris">x</button>
                        </div>
                    </div>
                    <button type="button" id="add-purchase-row" class="btn btn-ghost btn-sm"><x-icon name="plus" :size="15" /> Tambah bahan</button>
                    <input name="note" class="input input-sm" placeholder="Catatan pengajuan (opsional)" maxlength="255">
                    <button type="submit" class="btn btn-primary w-full">Kirim pengajuan belanja</button>
                </form>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Catat pemakaian bahan</h2>
                <p class="text-[13px] text-ink-soft">Untuk test, bahan rusak/tidak layak, atau pemakaian lain di luar penjualan.</p>
                <form method="POST" action="{{ route('inventory.usage.store') }}" class="mt-3 space-y-2">
                    @csrf
                    <select name="ingredient_id" class="input input-sm" required>
                        <option value="">Pilih bahan</option>
                        @foreach ($ingredients as $ingredient)
                            <option value="{{ $ingredient->id }}">{{ $ingredient->name }} (sisa {{ number_format($ingredient->stock_qty, 0, ',', '.') }} {{ $ingredient->base_unit }})</option>
                        @endforeach
                    </select>
                    <div class="grid grid-cols-2 gap-2">
                        <input name="qty" type="number" min="1" class="input input-sm tnum" placeholder="Jumlah" required>
                        <select name="usage_category" class="input input-sm" required>
                            @foreach (\App\Models\IngredientMovement::USAGE_REASONS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input name="note" class="input input-sm" placeholder="Keterangan (opsional)" maxlength="120">
                    <button type="submit" class="btn btn-secondary w-full">Simpan pemakaian</button>
                </form>
            </div>

            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Riwayat pemakaian terbaru</h2>
                <div class="mt-3 space-y-2">
                    @forelse ($usageMovements as $movement)
                        @php
                            $isReversal = $movement->type === 'use_reversal';
                            $isReversed = in_array((int) $movement->id, $reversedIds, true);
                        @endphp
                        <div class="rounded-lg border border-line bg-ivory p-3 text-[13px]">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium text-espresso">{{ $movement->ingredient?->name ?? '-' }} - {{ \App\Models\IngredientMovement::usageLabel($movement->usage_category) }}</p>
                                    <p class="text-[12px] text-ink-soft">{{ $movement->reason }} - {{ $movement->user?->name ?? '-' }} - {{ $movement->created_at?->format('d/m H:i') }}</p>
                                </div>
                                <span class="tnum shrink-0 font-semibold {{ $movement->qty_delta < 0 ? 'text-danger' : 'text-success' }}">{{ $movement->qty_delta > 0 ? '+' : '' }}{{ number_format($movement->qty_delta, 0, ',', '.') }}</span>
                            </div>
                            @if ($isReversal)
                                <p class="mt-1 text-[11px] text-success">Koreksi dari catatan #{{ $movement->reversal_of_id }}</p>
                            @elseif ($isReversed)
                                <p class="mt-1 text-[11px] text-ink-soft">Sudah dikoreksi</p>
                            @else
                                <form method="POST" action="{{ route('inventory.usage.reverse', $movement) }}" class="mt-2" onsubmit="return confirm('Koreksi pemakaian ini dan kembalikan stok?')">
                                    @csrf
                                    <button type="submit" class="text-[12px] font-semibold text-caramel underline-offset-2 hover:underline">Koreksi / kembalikan stok</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-ink-soft">Belum ada catatan pemakaian.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Pengajuan belanja {{ $stationTitle }}</h2>
                <div class="mt-3 space-y-3">
                    @forelse ($purchases as $purchase)
                        <div class="rounded-xl border border-line bg-ivory p-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-espresso">Belanja #{{ $purchase->id }} - {{ $purchase->stationLabel() }}</p>
                                    <p class="text-[12px] text-ink-soft">Oleh {{ $purchase->requester?->name ?? '-' }} - {{ $purchase->created_at?->format('d/m H:i') }}</p>
                                </div>
                                <span class="badge {{ $purchase->status === 'pending' ? 'badge-warning' : ($purchase->status === 'approved' ? 'badge-success' : ($purchase->status === 'rejected' ? 'badge-danger' : 'badge-neutral')) }}">{{ $purchase->statusLabel() }}</span>
                            </div>
                            <ul class="mt-2 space-y-1 text-[13px] text-ink-soft">
                                @foreach ($purchase->items as $item)
                                    <li class="flex items-center justify-between gap-2">
                                        <span>{{ $item->ingredient?->name }} - {{ number_format($item->qty, 0, ',', '.') }} {{ $item->ingredient?->base_unit }}</span>
                                        <span class="tnum">{{ $item->estimated_cost ? 'Rp'.number_format($item->estimated_cost, 0, ',', '.') : '-' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($purchase->note)
                                <p class="mt-1 text-[12px] text-ink-soft">Catatan: {{ $purchase->note }}</p>
                            @endif
                            @if ($purchase->status === 'rejected' && $purchase->rejected_reason)
                                <p class="mt-1 text-[12px] text-danger">Ditolak: {{ $purchase->rejected_reason }}</p>
                            @endif
                            @if ($purchase->status === 'approved')
                                <form method="POST" action="{{ route('purchase.receive', $purchase) }}" class="mt-3 space-y-2 rounded-lg border border-walnut/40 bg-paper p-3">
                                    @csrf
                                    <p class="text-[12px] font-semibold text-espresso">Barang sudah dibeli? Catat penerimaan:</p>
                                    @foreach ($purchase->items as $item)
                                        <div class="grid grid-cols-[minmax(0,1fr)_6.5rem_8rem] items-center gap-2">
                                            <span class="truncate text-[12px] text-ink-soft">{{ $item->ingredient?->name }}</span>
                                            <input name="items[{{ $item->id }}][received_qty]" type="number" min="0" value="{{ $item->qty }}" class="input input-sm tnum" placeholder="Qty" aria-label="Qty diterima">
                                            <input name="items[{{ $item->id }}][received_cost]" type="text" inputmode="numeric" data-rupiah value="{{ $item->estimated_cost }}" class="input input-sm tnum" placeholder="Total Rp" aria-label="Total harga">
                                        </div>
                                    @endforeach
                                    <button type="submit" class="btn btn-primary btn-sm w-full">Simpan penerimaan barang</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-ink-soft">Belum ada pengajuan belanja untuk station ini.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const rows = document.getElementById('purchase-rows');
            const addBtn = document.getElementById('add-purchase-row');
            if (!rows || !addBtn) return;
            let next = 1;

            const wireRemove = (row) => {
                row.querySelector('[data-remove-purchase]')?.addEventListener('click', () => {
                    if (rows.children.length > 1) row.remove();
                });
            };
            rows.querySelectorAll('[data-purchase-row]').forEach(wireRemove);

            addBtn.addEventListener('click', () => {
                const index = next++;
                const row = document.createElement('div');
                row.dataset.purchaseRow = '';
                row.className = 'grid gap-2 sm:grid-cols-[minmax(0,1fr)_7rem_9rem_2.25rem]';
                row.innerHTML = `
                    <select name="items[${index}][ingredient_id]" class="input input-sm" required>
                        <option value="">Pilih bahan</option>
                        @foreach ($ingredients as $ingredient)
                            <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }}){{ $ingredient->isShared() ? ' - Shared' : '' }}</option>
                        @endforeach
                    </select>
                    <input name="items[${index}][qty]" type="number" min="1" class="input input-sm tnum" placeholder="Qty" required>
                    <input name="items[${index}][estimated_cost]" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Estimasi Rp">
                    <button type="button" data-remove-purchase class="btn btn-danger btn-sm px-0" aria-label="Hapus baris">x</button>
                `;
                wireRemove(row);
                rows.appendChild(row);
            });
        })();
    </script>
@endpush
