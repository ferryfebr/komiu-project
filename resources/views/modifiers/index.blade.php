@extends('layouts.app')

@section('title', 'Opsi Menu - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Opsi Menu</h1>
            <p class="mt-1 text-sm text-ink-soft">Opsi cepat yang muncul saat pelanggan memesan menu, misalnya level gula, level es, atau topping. Menu tambahan seperti extra shot / susu almond ada di kategori Additional.</p>
        </div>
    </div>

    <div class="mt-4 rounded-lg border border-line bg-ivory p-4 text-sm text-ink-soft">
        <p class="font-medium text-espresso">Cara pakai</p>
        <ol class="mt-1 list-decimal space-y-1 pl-5">
            <li>Buat kelompok, misalnya Gula atau Es.</li>
            <li>Tambah pilihan di dalamnya, misalnya Normal, Less Sugar, No Sugar.</li>
            <li>Pasang opsi ke menu lewat halaman Menu &rarr; Resep.</li>
        </ol>
    </div>

    <details class="card mt-4">
        <summary class="flex cursor-pointer items-center justify-between px-4 py-3">
            <span class="text-base font-semibold text-espresso">Buat kelompok pilihan</span>
            <span class="flex items-center gap-1 text-sm font-medium text-walnut">Buka <x-icon name="chevron-right" :size="16" /></span>
        </summary>
        <div class="border-t border-line p-4">
            <form method="POST" action="{{ route('modifiers.group.store') }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="lg:col-span-2">
                        <label class="label" for="group-name">Nama kelompok</label>
                        <input id="group-name" name="name" class="input input-sm" placeholder="mis. Gula" required maxlength="60">
                    </div>
                    <div>
                        <label class="label" for="group-selection">Aturan pilih</label>
                        <select id="group-selection" name="selection" class="input input-sm" required>
                            <option value="single">Hanya boleh pilih satu</option>
                            <option value="multi">Boleh pilih lebih dari satu</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="group-max">Maks. pilihan</label>
                        <input id="group-max" name="max_select" type="number" min="1" max="50" class="input input-sm tnum" placeholder="Opsional">
                    </div>
                    <div>
                        <label class="label" for="group-sort">Urutan</label>
                        <input id="group-sort" name="sort_order" type="number" min="0" max="999" class="input input-sm tnum" value="0">
                    </div>
                    <div class="flex items-end gap-4 lg:col-span-2">
                        <input type="hidden" name="is_active" value="0">
                        <label class="flex items-center gap-2 text-sm text-espresso">
                            <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-walnut"> Aktif
                        </label>
                        <input type="hidden" name="is_required" value="0">
                        <label class="flex items-center gap-2 text-sm text-espresso">
                            <input type="checkbox" name="is_required" value="1" class="h-4 w-4 rounded border-walnut"> Wajib dipilih
                        </label>
                    </div>
                    <div class="flex items-end justify-end lg:col-span-1">
                        <button type="submit" class="btn btn-primary btn-sm">Tambah kelompok</button>
                    </div>
                </div>
            </form>
        </div>
    </details>

    <div class="mt-4 space-y-3">
        @forelse ($groups as $group)
            <details class="card">
                <summary class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-base font-semibold text-espresso">{{ $group->name }}</span>
                            <span class="badge badge-neutral">{{ $group->options->count() }} pilihan</span>
                            @if ($group->is_required)<span class="badge badge-warning">Wajib dipilih</span>@endif
                            <span class="badge {{ $group->is_active ? 'badge-success' : 'badge-danger' }}">{{ $group->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        <p class="mt-1 text-[12px] text-ink-soft">{{ $group->selection === 'single' ? 'Hanya boleh pilih satu' : 'Boleh pilih lebih dari satu' }}{{ $group->max_select ? ' - maks. '.$group->max_select : '' }}</p>
                    </div>
                    <span class="flex shrink-0 items-center gap-1 text-sm font-medium text-walnut">Kelola <x-icon name="chevron-right" :size="16" /></span>
                </summary>

                <div class="space-y-3 border-t border-line p-4">
                    <div class="flex flex-wrap gap-2">
                        <details class="text-left">
                            <summary class="btn btn-secondary btn-sm inline-flex cursor-pointer">Edit kelompok</summary>
                            <form method="POST" action="{{ route('modifiers.group.update', $group) }}" class="mt-2 w-80 space-y-2 rounded-lg border border-line bg-paper p-3">
                                @csrf
                                @method('PUT')
                                <div>
                                    <label class="label">Nama kelompok</label>
                                    <input name="name" value="{{ $group->name }}" class="input input-sm" required maxlength="60">
                                </div>
                                <div>
                                    <label class="label">Aturan pilih</label>
                                    <select name="selection" class="input input-sm">
                                        <option value="single" @selected($group->selection === 'single')>Hanya boleh pilih satu</option>
                                        <option value="multi" @selected($group->selection === 'multi')>Boleh pilih lebih dari satu</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="label">Maks. pilihan</label>
                                        <input name="max_select" type="number" min="1" max="50" value="{{ $group->max_select }}" class="input input-sm tnum" placeholder="Opsional">
                                    </div>
                                    <div>
                                        <label class="label">Urutan</label>
                                        <input name="sort_order" type="number" min="0" max="999" value="{{ $group->sort_order }}" class="input input-sm tnum">
                                    </div>
                                </div>
                                <input type="hidden" name="is_active" value="0">
                                <label class="flex items-center gap-2 text-sm text-espresso"><input type="checkbox" name="is_active" value="1" @checked($group->is_active) class="h-4 w-4 rounded border-walnut"> Aktif</label>
                                <input type="hidden" name="is_required" value="0">
                                <label class="flex items-center gap-2 text-sm text-espresso"><input type="checkbox" name="is_required" value="1" @checked($group->is_required) class="h-4 w-4 rounded border-walnut"> Wajib dipilih</label>
                                <button type="submit" class="btn btn-primary btn-sm w-full">Simpan kelompok</button>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('modifiers.group.destroy', $group) }}" onsubmit="return confirm('Hapus kelompok pilihan ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Hapus kelompok</button>
                        </form>
                    </div>

                    <div class="divide-y divide-line rounded-lg border border-line bg-paper">
                        @forelse ($group->options as $option)
                            <div class="flex flex-wrap items-start justify-between gap-3 px-3 py-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-espresso">{{ $option->name }}</p>
                                        @if ($option->is_default)<span class="badge badge-success">Otomatis terpilih</span>@endif
                                        <span class="badge badge-neutral">+Rp{{ number_format($option->price_delta, 0, ',', '.') }}</span>
                                        @if (! $option->is_active)<span class="badge badge-danger">Nonaktif</span>@endif
                                    </div>
                                    <p class="mt-0.5 text-[12px] text-ink-soft">Teks di tiket: {{ $option->short_label }}</p>
                                </div>

                                <div class="flex flex-wrap gap-1">
                                    <details class="text-left">
                                        <summary class="btn btn-secondary btn-sm inline-flex cursor-pointer">Edit</summary>
                                        <form method="POST" action="{{ route('modifiers.option.update', $option) }}" class="mt-2 w-80 space-y-2 rounded-lg border border-line bg-ivory p-3">
                                            @csrf
                                            @method('PUT')
                                            <div>
                                                <label class="label">Nama pilihan</label>
                                                <input name="name" value="{{ $option->name }}" class="input input-sm" required maxlength="60">
                                            </div>
                                            <div>
                                                <label class="label">Teks di tiket</label>
                                                <input name="short_label" value="{{ $option->short_label }}" class="input input-sm" required maxlength="30">
                                            </div>
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="label">Harga tambahan</label>
                                                    <input name="price_delta" type="number" min="0" value="{{ $option->price_delta }}" class="input input-sm tnum">
                                                </div>
                                                <div>
                                                    <label class="label">Urutan</label>
                                                    <input name="sort_order" type="number" min="0" value="{{ $option->sort_order }}" class="input input-sm tnum">
                                                </div>
                                            </div>
                                            <input type="hidden" name="is_default" value="0">
                                            <label class="flex items-center gap-2 text-sm text-espresso"><input type="checkbox" name="is_default" value="1" @checked($option->is_default) class="h-4 w-4 rounded border-walnut"> Otomatis terpilih</label>
                                            <input type="hidden" name="is_active" value="0">
                                            <label class="flex items-center gap-2 text-sm text-espresso"><input type="checkbox" name="is_active" value="1" @checked($option->is_active) class="h-4 w-4 rounded border-walnut"> Aktif</label>
                                            <button type="submit" class="btn btn-primary btn-sm w-full">Simpan pilihan</button>
                                        </form>
                                    </details>

                                    <details class="text-left">
                                        <summary class="btn btn-secondary btn-sm inline-flex cursor-pointer">Atur bahan</summary>
                                        <div class="mt-2 w-96 space-y-2 rounded-lg border border-line bg-ivory p-3">
                                            <p class="text-[12px] text-ink-soft">Opsional. Atur pengaruh pilihan ini ke pemakaian bahan.</p>

                                            @forelse ($option->effects as $effect)
                                                <div class="flex items-center justify-between gap-2 rounded-md bg-paper px-2 py-1 text-[12px]">
                                                    <span class="text-espresso">
                                                        @if ($effect->mode === 'multiply')
                                                            Ubah jumlah {{ $effect->target_tag ? 'bahan berpenanda '.$effect->target_tag : 'bahan '.$effect->targetIngredient?->name }} menjadi {{ $effect->value }}%
                                                        @elseif ($effect->mode === 'add')
                                                            Tambah {{ $effect->value }} {{ $effect->targetIngredient?->base_unit }} {{ $effect->targetIngredient?->name }}
                                                        @else
                                                            Ganti {{ $effect->target_tag ? 'bahan berpenanda '.$effect->target_tag : 'bahan '.$effect->targetIngredient?->name }} dengan {{ $effect->replacementIngredient?->name }}
                                                        @endif
                                                    </span>
                                                    <form method="POST" action="{{ route('modifiers.effect.destroy', $effect) }}" onsubmit="return confirm('Hapus aturan ini?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-ghost btn-sm">Hapus</button>
                                                    </form>
                                                </div>
                                            @empty
                                                <p class="text-[12px] text-ink-soft">Belum ada aturan bahan.</p>
                                            @endforelse

                                            <form method="POST" action="{{ route('modifiers.effect.store', $option) }}" class="space-y-2 border-t border-line pt-2">
                                                @csrf
                                                <div>
                                                    <label class="label">Jenis aturan</label>
                                                    <select name="mode" class="input input-sm">
                                                        <option value="multiply">Ubah jumlah bahan (%)</option>
                                                        <option value="add">Tambah jumlah bahan</option>
                                                        <option value="replace">Ganti bahan</option>
                                                    </select>
                                                </div>
                                                <div class="grid grid-cols-2 gap-2">
                                                    <div>
                                                        <label class="label">Penanda bahan</label>
                                                        <input name="target_tag" class="input input-sm" placeholder="mis. gula" maxlength="30">
                                                    </div>
                                                    <div>
                                                        <label class="label">Bahan terpengaruh</label>
                                                        <select name="target_ingredient_id" class="input input-sm">
                                                            <option value="">Pilih bahan</option>
                                                            @foreach ($ingredients as $ingredient)
                                                                <option value="{{ $ingredient->id }}">{{ $ingredient->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="grid grid-cols-2 gap-2">
                                                    <div>
                                                        <label class="label">Nilai</label>
                                                        <input name="value" type="number" class="input input-sm tnum" placeholder="mis. 50 atau 18">
                                                    </div>
                                                    <div>
                                                        <label class="label">Bahan pengganti</label>
                                                        <select name="replacement_ingredient_id" class="input input-sm">
                                                            <option value="">Untuk jenis Ganti bahan</option>
                                                            @foreach ($ingredients as $ingredient)
                                                                <option value="{{ $ingredient->id }}">{{ $ingredient->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                                <button type="submit" class="btn btn-secondary btn-sm">Tambah aturan</button>
                                            </form>
                                        </div>
                                    </details>

                                    <form method="POST" action="{{ route('modifiers.option.destroy', $option) }}" onsubmit="return confirm('Hapus pilihan ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <p class="px-3 py-3 text-sm text-ink-soft">Belum ada pilihan.</p>
                        @endforelse
                    </div>

                    <details>
                        <summary class="cursor-pointer text-sm font-medium text-walnut">Tambah pilihan</summary>
                        <form method="POST" action="{{ route('modifiers.option.store', $group) }}" class="mt-2 grid gap-2 rounded-lg border border-dashed border-line p-3 sm:grid-cols-6">
                            @csrf
                            <div class="sm:col-span-2">
                                <label class="label">Nama pilihan</label>
                                <input name="name" class="input input-sm" placeholder="mis. Less Sugar" required maxlength="60">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">Teks di tiket</label>
                                <input name="short_label" class="input input-sm" placeholder="mis. LESS SUGAR" required maxlength="30">
                            </div>
                            <div>
                                <label class="label">Harga tambahan</label>
                                <input name="price_delta" type="number" min="0" value="0" class="input input-sm tnum">
                            </div>
                            <div>
                                <label class="label">Urutan</label>
                                <input name="sort_order" type="number" min="0" value="0" class="input input-sm tnum">
                            </div>
                            <input type="hidden" name="is_default" value="0">
                            <label class="flex items-center gap-2 text-sm text-espresso sm:col-span-2"><input type="checkbox" name="is_default" value="1" class="h-4 w-4 rounded border-walnut"> Otomatis terpilih</label>
                            <input type="hidden" name="is_active" value="1">
                            <button type="submit" class="btn btn-primary btn-sm sm:col-span-2">Tambah pilihan</button>
                        </form>
                    </details>
                </div>
            </details>
        @empty
            <div class="card p-8 text-center text-ink-soft">
                <p class="font-medium text-espresso">Belum ada kelompok pilihan.</p>
                <p class="mt-1 text-sm">Mulai dengan tombol "Buat kelompok pilihan" di atas.</p>
            </div>
        @endforelse
    </div>
@endsection
