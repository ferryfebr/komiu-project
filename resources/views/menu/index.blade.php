@extends('layouts.app')

@section('title', 'Menu - Nara POS')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Menu</h1>
            <p class="mt-1 text-sm text-ink-soft">Kategori menentukan printer tujuan tiket dapur.</p>
        </div>
        <div class="flex gap-2">
            <span class="badge badge-neutral">{{ $categories->count() }} kategori</span>
            <span class="badge badge-warning">{{ $soldOut }} item habis</span>
        </div>
    </div>

    <div class="mt-5 grid gap-3 lg:grid-cols-2">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Tambah kategori</h2>
            <p class="text-[13px] text-ink-soft">Semua item dapur otomatis tercetak di printer dapur.</p>
            <form method="POST" action="{{ route('menu.category') }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input name="name" class="input input-sm flex-1" placeholder="Nama kategori" required maxlength="60">
                <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="plus" :size="15" /> Tambah</button>
            </form>
        </div>

        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Tambah menu</h2>
            <form method="POST" action="{{ route('menu.item') }}" class="mt-3 grid grid-cols-2 gap-2">
                @csrf
                <div class="col-span-2">
                    <input name="name" class="input input-sm" placeholder="Nama menu" required maxlength="80">
                </div>
                <select name="category_id" class="input input-sm" required>
                    <option value="">Kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" data-food="{{ str_contains(strtolower($category->name), 'makanan') ? '1' : '0' }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                <input name="price" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Harga dasar" required>
                <input name="hpp" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Harga HPP (opsional)">
                <div data-tanpa-nasi-fields class="col-span-2 grid grid-cols-2 gap-2" hidden>
                    <input name="price_tanpa_nasi" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Harga tanpa nasi (opsional)">
                    <input name="hpp_tanpa_nasi" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="HPP tanpa nasi (opsional)">
                </div>

                <div class="col-span-2 mt-1">
                    <p class="label">Varian / ukuran (opsional)</p>
                    <div id="variant-rows" class="space-y-2"></div>
                    <button type="button" id="add-variant" class="btn btn-ghost btn-sm mt-2">
                        <x-icon name="plus" :size="15" /> Tambah varian
                    </button>
                </div>

                <button type="submit" class="btn btn-primary btn-sm col-span-2">Tambah menu</button>
            </form>
        </div>
    </div>

    <div class="mt-4 space-y-3">
        @foreach ($categories as $category)
            <div class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 bg-ivory px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-walnut text-white">
                            @if ($category->name === 'Snack' || $category->name === 'Dessert')
                                <x-icon name="cake" :size="16" />
                            @elseif ($category->name === 'Minuman')
                                <x-icon name="coffee" :size="16" />
                            @else
                                <x-icon name="utensils" :size="16" />
                            @endif
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-espresso">{{ $category->name }}</p>
                            <p class="text-[12px] text-ink-soft">Cetak otomatis ke printer dapur</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="badge badge-neutral">{{ $category->menuItems->count() }} item</span>
                        <button type="button" data-modal-open="#category-edit-{{ $category->id }}" class="btn btn-secondary btn-sm">Edit</button>
                        <form method="POST" action="{{ route('menu.category.destroy', $category) }}" onsubmit="return confirm('Hapus kategori ini? Pastikan sudah tidak ada menu di dalamnya.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th class="num">Harga</th>
                                <th class="num">HPP</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($category->menuItems as $item)
                                <tr>
                                    <td>
                                        <p class="font-medium">{{ $item->name }}</p>
                                        @if ($item->variants->count())
                                            <p class="text-[12px] text-ink-soft">
                                                Varian:
                                                {{ $item->variants->map(fn ($v) => $v->name.' (Rp'.number_format($v->price, 0, ',', '.').')')->join(', ') }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="num">Rp{{ number_format($item->price, 0, ',', '.') }}</td>
                                    <td class="num">
                                        @if ($item->hpp !== null)
                                            Rp{{ number_format($item->hpp, 0, ',', '.') }}
                                        @else
                                            <span class="badge badge-warning">HPP belum diisi</span>
                                        @endif
                                        @if ($item->price_tanpa_nasi !== null || $item->hpp_tanpa_nasi !== null)
                                            <p class="mt-1 text-[11px] text-ink-soft">
                                                Tanpa nasi:
                                                {{ $item->price_tanpa_nasi !== null ? 'Rp'.number_format($item->price_tanpa_nasi, 0, ',', '.') : '-' }}
                                                / HPP {{ $item->hpp_tanpa_nasi !== null ? 'Rp'.number_format($item->hpp_tanpa_nasi, 0, ',', '.') : '-' }}
                                            </p>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($item->is_available)
                                            <span class="badge badge-success"><x-icon name="check" :size="13" /> Tersedia</span>
                                        @else
                                            <span class="badge badge-danger"><x-icon name="ban" :size="13" /> Habis</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        <button type="button" data-modal-open="#menu-edit-{{ $item->id }}" class="btn btn-secondary btn-sm">Edit</button>
                                        <form method="POST" action="{{ route('menu.toggle', $item) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary btn-sm">{{ $item->is_available ? 'Tandai habis' : 'Tandai tersedia' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('menu.destroy', $item) }}" class="inline" onsubmit="return confirm('Hapus menu ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-ink-soft">Belum ada menu di kategori ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    @foreach ($categories as $category)
        <div id="category-edit-{{ $category->id }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-espresso/40 px-4">
            <div class="w-full max-w-sm rounded-xl bg-paper p-5 shadow-xl">
                <div class="flex items-start justify-between">
                    <h3 class="text-base font-semibold text-espresso">Edit Kategori</h3>
                    <button type="button" data-modal-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                </div>
                <form method="POST" action="{{ route('menu.category.update', $category) }}" class="mt-4 space-y-2">
                    @csrf
                    @method('PUT')
                    <input name="name" value="{{ $category->name }}" class="input input-sm" required maxlength="60">
                    <input name="sort_order" type="number" min="0" max="999" value="{{ $category->sort_order }}" class="input input-sm tnum" placeholder="Urutan">
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button type="button" data-modal-close class="btn btn-secondary w-full">Batal</button>
                        <button type="submit" class="btn btn-primary w-full">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        @foreach ($category->menuItems as $item)
            <div id="menu-edit-{{ $item->id }}" data-modal class="fixed inset-0 z-[70] hidden items-center justify-center bg-espresso/40 px-4">
                <div class="w-full max-w-md rounded-xl bg-paper p-5 shadow-xl">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-espresso">Edit Menu</h3>
                            <p class="text-sm text-ink-soft">{{ $item->name }}</p>
                        </div>
                        <button type="button" data-modal-close class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
                    </div>
                    <form method="POST" action="{{ route('menu.update', $item) }}" data-variant-editor data-next-index="{{ $item->variants->count() }}" class="mt-4 max-h-[65vh] space-y-2 overflow-y-auto pr-1">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="variants_managed" value="1">
                        <input name="name" value="{{ $item->name }}" class="input input-sm" required maxlength="80">
                        <div class="grid grid-cols-2 gap-2">
                            <input name="price" type="text" inputmode="numeric" data-rupiah value="{{ $item->price }}" class="input input-sm tnum" required placeholder="Harga">
                            <input name="hpp" type="text" inputmode="numeric" data-rupiah value="{{ $item->hpp }}" class="input input-sm tnum" placeholder="HPP">
                        </div>
                        <div data-tanpa-nasi-fields class="grid grid-cols-2 gap-2" hidden>
                            <input name="price_tanpa_nasi" type="text" inputmode="numeric" data-rupiah value="{{ $item->price_tanpa_nasi }}" class="input input-sm tnum" placeholder="Harga tanpa nasi">
                            <input name="hpp_tanpa_nasi" type="text" inputmode="numeric" data-rupiah value="{{ $item->hpp_tanpa_nasi }}" class="input input-sm tnum" placeholder="HPP tanpa nasi">
                        </div>
                        <select name="category_id" class="input input-sm">
                            @foreach ($categories as $option)
                                <option value="{{ $option->id }}" data-food="{{ str_contains(strtolower($option->name), 'makanan') ? '1' : '0' }}" @selected($option->id === $item->category_id)>{{ $option->name }}</option>
                            @endforeach
                        </select>

                        <div>
                            <p class="label">Varian / sambal (opsional)</p>
                            <div data-variant-rows class="space-y-2">
                                @foreach ($item->variants as $variant)
                                    <div data-variant-row class="flex gap-2">
                                        <input type="hidden" name="variants[{{ $loop->index }}][id]" value="{{ $variant->id }}">
                                        <input name="variants[{{ $loop->index }}][name]" value="{{ $variant->name }}" class="input input-sm flex-1" placeholder="Nama varian" maxlength="40">
                                        <input name="variants[{{ $loop->index }}][price]" type="text" inputmode="numeric" data-rupiah value="{{ $variant->price }}" class="input input-sm w-24 tnum" placeholder="Harga">
                                        <input name="variants[{{ $loop->index }}][hpp]" type="text" inputmode="numeric" data-rupiah value="{{ $variant->hpp }}" class="input input-sm w-24 tnum" placeholder="HPP">
                                        <button type="button" data-remove-variant class="btn btn-danger btn-sm" aria-label="Hapus varian">Hapus</button>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" data-add-variant class="btn btn-ghost btn-sm mt-2">
                                <x-icon name="plus" :size="15" /> Tambah varian
                            </button>
                        </div>

                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <button type="button" data-modal-close class="btn btn-secondary w-full">Batal</button>
                            <button type="submit" class="btn btn-primary w-full">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endforeach

    <template id="variant-template">
        <div data-variant-row class="flex gap-2">
            <input name="variants[__INDEX__][name]" class="input input-sm flex-1" placeholder="Nama varian (mis. Jumbo)">
            <input name="variants[__INDEX__][price]" type="text" inputmode="numeric" data-rupiah class="input input-sm w-28 tnum" placeholder="Harga">
            <input name="variants[__INDEX__][hpp]" type="text" inputmode="numeric" data-rupiah class="input input-sm w-24 tnum" placeholder="HPP">
            <button type="button" data-remove-variant class="btn btn-danger btn-sm" aria-label="Hapus varian">Hapus</button>
        </div>
    </template>
@endsection

@push('scripts')
    @vite('resources/js/menu.js')
@endpush
