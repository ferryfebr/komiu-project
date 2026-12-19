@extends('layouts.app')

@section('title', 'Bahan - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Bahan</h1>
            <p class="mt-1 text-sm text-ink-soft">Satuan dasar, kemasan, stok minimum, dan penanda bahan.</p>
        </div>
        <a href="{{ route('stock.index') }}" class="btn btn-secondary btn-sm">Buka halaman stok</a>
    </div>

    <div class="card mt-5 p-4">
        <h2 class="text-base font-semibold text-espresso">Tambah bahan</h2>
        <form method="POST" action="{{ route('ingredients.store') }}" class="mt-3 space-y-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="lg:col-span-2">
                    <label class="label" for="name">Nama bahan</label>
                    <input id="name" name="name" class="input input-sm" required maxlength="80" value="{{ old('name') }}" placeholder="mis. Susu">
                    @error('name')<p class="mt-1 text-[12px] text-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="station">Station</label>
                    <select id="station" name="station" class="input input-sm" required>
                        @foreach (['kitchen' => 'Kitchen', 'bar' => 'Bar', 'shared' => 'Shared (dipakai keduanya)'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('station', 'kitchen') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="base_unit">Satuan dasar</label>
                    <select id="base_unit" name="base_unit" class="input input-sm" required>
                        @foreach (['g' => 'gram (g)', 'ml' => 'mililiter (ml)'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('base_unit') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="pack_size">Isi per kemasan</label>
                    <input id="pack_size" name="pack_size" type="number" min="1" class="input input-sm tnum" required value="{{ old('pack_size', 1) }}">
                </div>
                <div>
                    <label class="label" for="pack_label">Label kemasan</label>
                    <input id="pack_label" name="pack_label" class="input input-sm" maxlength="40" placeholder="mis. 1 liter" value="{{ old('pack_label') }}">
                </div>
                <div>
                    <label class="label" for="min_stock">Stok minimum</label>
                    <input id="min_stock" name="min_stock" type="number" min="0" class="input input-sm tnum" value="{{ old('min_stock', 0) }}">
                </div>
                <div class="lg:col-span-2">
                    <label class="label" for="modifier_tag">Penanda bahan</label>
                    <input id="modifier_tag" name="modifier_tag" class="input input-sm" maxlength="30" placeholder="mis. gula" value="{{ old('modifier_tag') }}">
                    <p class="mt-1 text-[11px] text-ink-soft">Dipakai untuk aturan pilihan, mis. "kurangi gula".</p>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="btn btn-primary btn-sm">Tambah bahan</button>
            </div>
        </form>
    </div>

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Satuan</th>
                    <th>Kemasan</th>
                    <th class="num">Stok</th>
                    <th class="num">Min.</th>
                    <th class="num">Rata-rata / 1.000</th>
                    <th>Penanda</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($ingredients as $ingredient)
                    <tr>
                        <td>
                            <p class="font-medium text-espresso">{{ $ingredient->name }} @if ($ingredient->is_dummy)<span class="badge badge-warning ml-1">Dummy</span>@endif</p>
                            <span class="badge {{ $ingredient->station === 'shared' ? 'badge-warning' : ($ingredient->station === 'bar' ? 'badge-neutral' : 'badge-success') }} mt-1">{{ $ingredient->stationLabel() }}</span>
                        </td>
                        <td class="text-ink-soft">{{ $ingredient->base_unit }}</td>
                        <td class="text-ink-soft">{{ $ingredient->pack_label ?: '-' }} ({{ number_format($ingredient->pack_size, 0, ',', '.') }} {{ $ingredient->base_unit }})</td>
                        <td class="num {{ $ingredient->isBelowMinimum() ? 'text-danger font-semibold' : '' }}">{{ number_format($ingredient->stock_qty, 0, ',', '.') }}</td>
                        <td class="num text-ink-soft">{{ number_format($ingredient->min_stock, 0, ',', '.') }}</td>
                        <td class="num">Rp{{ number_format($ingredient->avg_cost_k, 0, ',', '.') }}</td>
                        <td class="text-ink-soft">{{ $ingredient->modifier_tag ?: '-' }}</td>
                        <td>
                            @if ($ingredient->is_active)
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Aktif</span>
                            @else
                                <span class="badge badge-danger"><x-icon name="ban" :size="13" /> Nonaktif</span>
                            @endif
                            @if ($ingredient->isBelowMinimum())
                                <span class="badge badge-danger mt-1"><x-icon name="alert" :size="13" /> Di bawah minimum</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1">
                            <details class="inline-block text-left align-top">
                                <summary class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border border-line bg-paper text-espresso" title="Edit" aria-label="Edit bahan"><x-icon name="edit" :size="15" /></summary>
                                <form method="POST" action="{{ route('ingredients.update', $ingredient) }}" class="mt-2 w-72 space-y-2 rounded-lg border border-line bg-ivory p-3">
                                    @csrf
                                    @method('PUT')
                                    <input name="name" value="{{ $ingredient->name }}" class="input input-sm" required maxlength="80">
                                    <div class="grid grid-cols-2 gap-2">
                                        <select name="station" class="input input-sm">
                                            @foreach (['kitchen' => 'Kitchen', 'bar' => 'Bar', 'shared' => 'Shared'] as $value => $label)
                                                <option value="{{ $value }}" @selected($ingredient->station === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <select name="base_unit" class="input input-sm">
                                            @foreach (['g', 'ml'] as $unit)
                                                <option value="{{ $unit }}" @selected($ingredient->base_unit === $unit)>{{ $unit }}</option>
                                            @endforeach
                                        </select>
                                        <input name="pack_size" type="number" min="1" value="{{ $ingredient->pack_size }}" class="input input-sm tnum" required>
                                    </div>
                                    <input name="pack_label" value="{{ $ingredient->pack_label }}" class="input input-sm" placeholder="Label kemasan" maxlength="40">
                                    <div class="grid grid-cols-2 gap-2">
                                        <input name="min_stock" type="number" min="0" value="{{ $ingredient->min_stock }}" class="input input-sm tnum" placeholder="Stok minimum">
                                        <input name="modifier_tag" value="{{ $ingredient->modifier_tag }}" class="input input-sm" placeholder="Penanda bahan" maxlength="30">
                                    </div>
                                    <input type="hidden" name="is_active" value="0">
                                    <label class="flex items-center gap-2 text-sm text-espresso">
                                        <input type="checkbox" name="is_active" value="1" @checked($ingredient->is_active) class="h-4 w-4 rounded border-walnut">
                                        Aktif
                                    </label>
                                    <button type="submit" class="btn btn-primary btn-sm w-full">Simpan</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('ingredients.toggle', $ingredient) }}" class="inline">
                                @csrf
                                <button type="submit" class="flex h-8 w-8 items-center justify-center rounded-md border border-line bg-paper text-espresso" title="{{ $ingredient->is_active ? 'Nonaktifkan' : 'Aktifkan' }}" aria-label="{{ $ingredient->is_active ? 'Nonaktifkan' : 'Aktifkan' }} bahan">
                                    <x-icon :name="$ingredient->is_active ? 'ban' : 'check'" :size="15" />
                                </button>
                            </form>
                            <form method="POST" action="{{ route('ingredients.destroy', $ingredient) }}" class="inline" onsubmit="return confirm('Hapus bahan ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="flex h-8 w-8 items-center justify-center rounded-md border border-danger/40 bg-paper text-danger" title="Hapus" aria-label="Hapus bahan">
                                    <x-icon name="trash" :size="15" />
                                </button>
                            </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-8 text-center text-ink-soft">Belum ada bahan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
