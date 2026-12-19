@extends('layouts.app')

@section('title', 'Diskon Menu - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[12px] font-semibold uppercase tracking-[0.2em] text-caramel">Menu &amp; Harga</p>
            <h1 class="mt-1 font-display text-[28px] font-semibold text-espresso">Diskon Menu</h1>
            <p class="mt-1 text-sm text-ink-soft">Pilih menu yang sedang diskon, atur persen atau nominal. Harga di kasir otomatis memakai harga diskon.</p>
        </div>
        <span class="badge badge-neutral">Khusus Owner / SPV</span>
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">{{ $errors->first() }}</div>
    @endif

    <div class="mt-4 flex flex-wrap gap-2">
        <a href="{{ route('discount.index') }}"
           class="badge {{ ! $selectedCategory ? 'bg-walnut text-white' : 'badge-neutral' }}">Semua Kategori</a>
        @foreach ($categories as $category)
            <a href="{{ route('discount.index', ['category' => $category->id]) }}"
               class="badge {{ (int) $selectedCategory === (int) $category->id ? 'bg-walnut text-white' : 'badge-neutral' }}">
                {{ $category->name }} ({{ $category->menuItems->count() }})
            </a>
        @endforeach
    </div>

    <div class="mt-5 space-y-6">
        @foreach ($categories as $category)
            @if ($selectedCategory && (int) $selectedCategory !== (int) $category->id)
                @continue
            @endif
            <section>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-espresso">{{ $category->name }}</h2>
                    <span class="badge {{ $category->station === 'bar' ? 'badge-warning' : 'badge-neutral' }}">{{ $category->stationLabel() }}</span>
                    <span class="text-[12px] text-ink-soft">{{ $category->menuItems->count() }} menu</span>
                </div>

                @if ($category->menuItems->isEmpty())
                    <div class="card mt-2 p-5 text-sm text-ink-soft">Belum ada menu di kategori ini.</div>
                @else
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($category->menuItems as $item)
                            @php
                                $discount = $item->discount;
                                $finalPrice = $discount ? $discount->applyTo((int) $item->price) : (int) $item->price;
                            @endphp
                            <div class="card overflow-hidden">
                                <div class="relative h-24 bg-gradient-to-br from-walnut/30 to-night">
                                    @if ($item->imageUrl())
                                        <img src="{{ $item->imageUrl() }}" alt="{{ $item->name }}" class="h-full w-full object-cover">
                                    @else
                                        <span class="flex h-full w-full items-center justify-center text-2xl font-bold text-white/25">{{ strtoupper(mb_substr($item->name, 0, 1)) }}</span>
                                    @endif
                                    <div class="absolute left-2 top-2 flex gap-1.5">
                                        @if ($item->is_dummy)
                                            <span class="badge badge-warning">Dummy</span>
                                        @endif
                                        @if ($discount)
                                            <span class="badge bg-danger text-white">{{ $discount->label() }}</span>
                                        @else
                                            <span class="badge badge-neutral">Tanpa diskon</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="p-3">
                                    <p class="truncate text-sm font-semibold text-espresso">{{ $item->name }}</p>
                                    <div class="mt-1 flex flex-wrap items-baseline gap-2">
                                        @if ($discount && $finalPrice !== (int) $item->price)
                                            <span class="tnum text-[12px] text-ink-soft line-through">Rp{{ number_format($item->price, 0, ',', '.') }}</span>
                                            <span class="tnum text-base font-bold text-caramel">Rp{{ number_format($finalPrice, 0, ',', '.') }}</span>
                                        @else
                                            <span class="tnum text-base font-semibold text-espresso">Rp{{ number_format($item->price, 0, ',', '.') }}</span>
                                        @endif
                                    </div>

                                    <form method="POST" action="{{ route('discount.update', $item) }}" class="mt-3 grid grid-cols-[minmax(0,1fr)_6.5rem_auto] items-center gap-1.5">
                                        @csrf
                                        @method('PUT')
                                        <select name="discount_type" class="input input-sm" aria-label="Tipe diskon {{ $item->name }}">
                                            <option value="" @selected(! $discount)>Tanpa diskon</option>
                                            <option value="percent" @selected($discount?->type === 'percent')>Persen (%)</option>
                                            <option value="nominal" @selected($discount?->type === 'nominal')>Nominal (Rp)</option>
                                        </select>
                                        <input name="discount_value" type="number" min="0" class="input input-sm tnum" placeholder="Nilai" value="{{ $discount?->value }}" aria-label="Nilai diskon {{ $item->name }}">
                                        <button type="submit" class="btn btn-primary btn-sm px-3">Simpan</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endsection
