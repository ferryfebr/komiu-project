@extends('layouts.app')

@section('title', 'HPP & Margin - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">HPP &amp; margin</h1>
            <p class="mt-1 text-sm text-ink-soft">Dihitung dari resep dan harga bahan. Target margin {{ number_format($target, 0, ',', '.') }}%.</p>
        </div>
        <a href="{{ route('menu.index') }}" class="btn btn-secondary btn-sm">Kelola menu &amp; resep</a>
    </div>

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Menu</th>
                    <th>Sumber</th>
                    <th class="num">HPP</th>
                    <th class="num">Harga</th>
                    <th class="num">Margin</th>
                    <th class="num">Margin %</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $hasHpp = $row['has_recipe'] || $row['hpp'] > 0; @endphp
                    <tr>
                        <td>
                            <p class="font-medium text-espresso">{{ $row['name'] }}</p>
                            @if ($row['is_variant'])
                                <span class="badge badge-neutral mt-1">Ukuran</span>
                            @endif
                        </td>
                        <td>
                            @if ($row['has_recipe'])
                                <span class="badge badge-success">Resep</span>
                            @else
                                <span class="badge badge-warning">Manual</span>
                            @endif
                        </td>
                        <td class="num">
                            @if ($hasHpp)
                                Rp{{ number_format($row['hpp'], 0, ',', '.') }}
                            @else
                                <span class="badge badge-warning">Belum diisi</span>
                            @endif
                        </td>
                        <td class="num">Rp{{ number_format($row['price'], 0, ',', '.') }}</td>
                        <td class="num">{{ $hasHpp ? 'Rp'.number_format($row['margin'], 0, ',', '.') : '—' }}</td>
                        <td class="num font-semibold {{ ! $hasHpp ? 'text-ink-soft' : ($row['margin_pct'] < $target ? 'text-danger' : 'text-success') }}">{{ $hasHpp ? number_format($row['margin_pct'], 1, ',', '.').'%' : '—' }}</td>
                        <td>
                            @if (! $hasHpp)
                                <span class="badge badge-warning"><x-icon name="alert" :size="13" /> HPP manual</span>
                            @elseif ($row['margin_pct'] < $target)
                                <span class="badge badge-danger"><x-icon name="alert" :size="13" /> Di bawah target</span>
                            @else
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Aman</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <button type="button" data-modal-open="#hpp-detail-{{ $loop->index }}" class="btn btn-secondary btn-sm">Rincian</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-ink-soft">Belum ada menu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3">
        {{ $rows->links() }}
    </div>

    @foreach ($rows as $row)
        <div id="hpp-detail-{{ $loop->index }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-espresso/40 px-4">
            <div class="w-full max-w-lg rounded-xl bg-paper p-5 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-espresso">{{ $row['name'] }}</h3>
                        <p class="text-sm text-ink-soft">
                            {{ $row['has_recipe'] || $row['hpp'] > 0 ? 'HPP Rp'.number_format($row['hpp'], 0, ',', '.') : 'HPP manual belum diisi' }}
                            · Harga Rp{{ number_format($row['price'], 0, ',', '.') }}
                        </p>
                    </div>
                    <button type="button" data-modal-close class="text-ink-soft active:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                </div>

                <div class="mt-4 max-h-[55vh] space-y-4 overflow-y-auto">
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Bahan</p>
                        <table class="table mt-1">
                            <thead>
                                <tr>
                                    <th>Bahan</th>
                                    <th class="num">Qty</th>
                                    <th class="num">Rata-rata / 1.000</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($row['breakdown']['ingredients'] as $ingredient)
                                    <tr>
                                        <td class="font-medium text-espresso">{{ $ingredient['name'] }}</td>
                                        <td class="num">{{ number_format($ingredient['qty'], 0, ',', '.') }} {{ $ingredient['unit'] }}</td>
                                        <td class="num">Rp{{ number_format($ingredient['avg_cost_k'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="py-3 text-center text-ink-soft">Tidak ada bahan resep.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Biaya manual</p>
                        <div class="mt-1 space-y-1">
                            @forelse ($row['breakdown']['manual'] as $cost)
                                <div class="flex justify-between rounded-lg bg-ivory px-3 py-2 text-sm">
                                    <span class="text-ink-soft">{{ $cost['label'] }}</span>
                                    <span class="tnum font-medium text-espresso">Rp{{ number_format($cost['amount'], 0, ',', '.') }}</span>
                                </div>
                            @empty
                                <p class="text-sm text-ink-soft">Tidak ada biaya manual.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="flex justify-between rounded-lg bg-sand px-3 py-2 text-sm font-semibold">
                        <span>Total HPP</span>
                        <span class="tnum">Rp{{ number_format($row['breakdown']['hpp'], 0, ',', '.') }}</span>
                    </div>
                </div>

                <button type="button" data-modal-close class="btn btn-secondary mt-4 w-full">Tutup</button>
            </div>
        </div>
    @endforeach
@endsection
