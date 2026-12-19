@extends('layouts.app')

@section('title', 'Stok Bahan - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Stok bahan</h1>
            <p class="mt-1 text-sm text-ink-soft">Hitung stok fisik, catat bahan terbuang, dan lihat riwayat pergerakan stok.</p>
        </div>
        <a href="{{ route('ingredients.index') }}" class="btn btn-secondary btn-sm">Kelola bahan</a>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-3">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Catat waste</h2>
            <form method="POST" action="{{ route('stock.waste') }}" class="mt-3 space-y-3">
                @csrf
                <div>
                    <label class="label" for="waste-ingredient">Bahan</label>
                    <select id="waste-ingredient" name="ingredient_id" class="input input-sm" required>
                        <option value="">Pilih bahan</option>
                        @foreach ($ingredients as $ingredient)
                            <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="waste-qty">Jumlah</label>
                    <input id="waste-qty" name="qty" type="number" min="1" class="input input-sm tnum" placeholder="Jumlah" required>
                </div>
                <div>
                    <label class="label" for="waste-reason">Alasan</label>
                    <input id="waste-reason" name="reason" class="input input-sm" placeholder="mis. tumpah" maxlength="120" required>
                </div>
                <button type="submit" class="btn btn-danger btn-sm w-full">Simpan waste</button>
            </form>
        </div>

        <div class="card p-4 lg:col-span-2">
            <h2 class="text-base font-semibold text-espresso">Stok saat ini</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th class="num">Stok</th>
                            <th class="num">Min.</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ingredients as $ingredient)
                            <tr>
                                <td class="font-medium text-espresso">{{ $ingredient->name }}</td>
                                <td class="num">{{ number_format($ingredient->stock_qty, 0, ',', '.') }} {{ $ingredient->base_unit }}</td>
                                <td class="num text-ink-soft">{{ number_format($ingredient->min_stock, 0, ',', '.') }}</td>
                                <td>
                                    @if ($ingredient->isBelowMinimum())
                                        <span class="badge badge-danger"><x-icon name="alert" :size="13" /> Di bawah minimum</span>
                                    @else
                                        <span class="badge badge-success"><x-icon name="check" :size="13" /> Aman</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-ink-soft">Belum ada bahan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-espresso">Hitung stok fisik</h2>
                <p class="text-[13px] text-ink-soft">Isi jumlah stok fisik yang Anda hitung. Kosongkan bahan yang tidak dihitung.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('stock.opname') }}" class="mt-3 space-y-2">
            @csrf
            <div class="max-h-[360px] overflow-y-auto rounded-lg border border-line">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th class="num">Sistem</th>
                            <th class="num">Hitung fisik</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ingredients as $ingredient)
                            <tr>
                                <td class="font-medium text-espresso">{{ $ingredient->name }}</td>
                                <td class="num text-ink-soft">{{ number_format($ingredient->stock_qty, 0, ',', '.') }}</td>
                                <td class="num">
                                    <input name="counts[{{ $ingredient->id }}]" type="number" min="0" class="input input-sm w-28 tnum" placeholder="-">
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-center text-ink-soft">Belum ada bahan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <input name="note" class="input input-sm" placeholder="Catatan hitung stok (opsional)" maxlength="120">
            <button type="submit" class="btn btn-primary btn-sm">Simpan hasil hitung stok</button>
        </form>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Riwayat pergerakan</h2>
            <div class="mt-3 max-h-[420px] overflow-y-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Bahan</th>
                            <th>Tipe</th>
                            <th class="num">Delta</th>
                            <th class="num">Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($movements as $movement)
                            <tr>
                                <td class="text-ink-soft">{{ $movement->created_at?->format('d/m H:i') }}</td>
                                <td class="font-medium text-espresso">{{ $movement->ingredient?->name ?? '-' }}</td>
                                <td><span class="badge badge-neutral">{{ $movement->type }}</span></td>
                                <td class="num {{ $movement->qty_delta < 0 ? 'text-danger' : 'text-success' }}">{{ number_format($movement->qty_delta, 0, ',', '.') }}</td>
                                <td class="num">{{ number_format($movement->stock_after, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-ink-soft">Belum ada pergerakan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Riwayat hitung stok</h2>
            <div class="mt-3 space-y-2">
                @forelse ($opnames as $opname)
                    <div class="flex items-center justify-between rounded-lg border border-line bg-ivory px-3 py-2 text-sm">
                        <div>
                            <p class="font-medium text-espresso">Hitung stok #{{ $opname->id }}</p>
                            <p class="text-[12px] text-ink-soft">{{ $opname->finalized_at?->format('d/m/Y H:i') }} - {{ $opname->user?->name }}</p>
                        </div>
                        <span class="badge {{ $opname->status === 'final' ? 'badge-success' : 'badge-warning' }}">{{ $opname->status }}</span>
                    </div>
                @empty
                    <p class="text-sm text-ink-soft">Belum ada riwayat hitung stok.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
