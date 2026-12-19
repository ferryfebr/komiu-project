@extends('layouts.app')

@section('title', 'Resep '.$item->name.' - Komiu Project')

@section('content')
    @php
        $baseItemRows = ($baseRecipe?->items ?? collect())->map(fn ($row) => ['ingredient_id' => $row->ingredient_id, 'qty' => $row->qty])->values()->all();
        if ($baseItemRows === []) {
            $baseItemRows = [['ingredient_id' => '', 'qty' => '']];
        }
        $baseCostRows = ($baseRecipe?->costs ?? collect())->map(fn ($row) => ['label' => $row->label, 'amount' => $row->amount])->values()->all();
        if ($baseCostRows === []) {
            $baseCostRows = [['label' => '', 'amount' => '']];
        }
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Resep {{ $item->name }}</h1>
            <p class="mt-1 text-sm text-ink-soft">Resep dasar, resep khusus ukuran, biaya manual, dan pilihan tambahan.</p>
        </div>
        <a href="{{ route('menu.index') }}" class="btn btn-secondary btn-sm">Kembali ke menu</a>
    </div>

    @if ($item->track_stock)
        <div class="mt-4 rounded-lg border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
            Menu ini memakai stok menu. Matikan stok menu di form edit menu sebelum menyimpan resep bahan.
        </div>
    @endif

    <form method="POST" action="{{ route('menu.recipe.update', $item) }}" class="mt-4 space-y-4">
        @csrf
        @method('PUT')

        <div class="card p-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-espresso">Resep dasar</h2>
                    <p class="text-[13px] text-ink-soft">Berlaku untuk semua ukuran sebelum resep khusus.</p>
                </div>
                <button type="button" data-add-ingredient data-prefix="items" class="btn btn-secondary btn-sm">Tambah bahan</button>
            </div>

            <div class="mt-3 space-y-2" data-ingredient-rows="items">
                @foreach ($baseItemRows as $index => $row)
                    <div class="flex flex-wrap gap-2">
                        <select name="items[{{ $index }}][ingredient_id]" class="input input-sm flex-1">
                            <option value="">Pilih bahan</option>
                            @foreach ($ingredients as $ingredient)
                                <option value="{{ $ingredient->id }}" @selected((string) $row['ingredient_id'] === (string) $ingredient->id)>{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                            @endforeach
                        </select>
                        <input name="items[{{ $index }}][qty]" type="number" min="0" value="{{ $row['qty'] }}" class="input input-sm w-32 tnum" placeholder="Qty">
                        <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 flex items-center justify-between gap-2">
                <p class="text-[13px] font-medium text-ink-soft">Biaya manual (gas, listrik, tenaga)</p>
                <button type="button" data-add-cost data-prefix="costs" class="btn btn-secondary btn-sm">Tambah biaya</button>
            </div>
            <div class="mt-2 space-y-2" data-cost-rows="costs">
                @foreach ($baseCostRows as $index => $row)
                    <div class="flex flex-wrap gap-2">
                        <input name="costs[{{ $index }}][label]" value="{{ $row['label'] }}" class="input input-sm flex-1" placeholder="Label biaya" maxlength="60">
                        <input name="costs[{{ $index }}][amount]" type="number" min="0" value="{{ $row['amount'] }}" class="input input-sm w-40 tnum" placeholder="Rp per porsi">
                        <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
                    </div>
                @endforeach
            </div>
        </div>

        @foreach ($item->variants as $variant)
            @php
                $variantRecipe = $variantRecipes->get($variant->id);
                $variantItemRows = ($variantRecipe?->items ?? collect())->map(fn ($row) => ['ingredient_id' => $row->ingredient_id, 'qty' => $row->qty])->values()->all();
                if ($variantItemRows === []) {
                    $variantItemRows = [['ingredient_id' => '', 'qty' => '']];
                }
                $variantCostRows = ($variantRecipe?->costs ?? collect())->map(fn ($row) => ['label' => $row->label, 'amount' => $row->amount])->values()->all();
                if ($variantCostRows === []) {
                    $variantCostRows = [['label' => '', 'amount' => '']];
                }
                $prefix = 'variants['.$variant->id.'][items]';
                $costPrefix = 'variants['.$variant->id.'][costs]';
            @endphp
            <div class="card p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-espresso">Resep khusus ukuran {{ $variant->name }}</h2>
                        <p class="text-[13px] text-ink-soft">Isi jumlah 0 untuk menghapus bahan dari resep dasar.</p>
                    </div>
                    <button type="button" data-add-ingredient data-prefix="{{ $prefix }}" class="btn btn-secondary btn-sm">Tambah bahan</button>
                </div>

                <div class="mt-3 space-y-2" data-ingredient-rows="{{ $prefix }}">
                    @foreach ($variantItemRows as $index => $row)
                        <div class="flex flex-wrap gap-2">
                            <select name="variants[{{ $variant->id }}][items][{{ $index }}][ingredient_id]" class="input input-sm flex-1">
                                <option value="">Pilih bahan</option>
                                @foreach ($ingredients as $ingredient)
                                    <option value="{{ $ingredient->id }}" @selected((string) $row['ingredient_id'] === (string) $ingredient->id)>{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                                @endforeach
                            </select>
                            <input name="variants[{{ $variant->id }}][items][{{ $index }}][qty]" type="number" min="0" value="{{ $row['qty'] }}" class="input input-sm w-32 tnum" placeholder="Qty">
                            <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4 flex items-center justify-between gap-2">
                    <p class="text-[13px] font-medium text-ink-soft">Biaya manual varian</p>
                    <button type="button" data-add-cost data-prefix="{{ $costPrefix }}" class="btn btn-secondary btn-sm">Tambah biaya</button>
                </div>
                <div class="mt-2 space-y-2" data-cost-rows="{{ $costPrefix }}">
                    @foreach ($variantCostRows as $index => $row)
                        <div class="flex flex-wrap gap-2">
                            <input name="variants[{{ $variant->id }}][costs][{{ $index }}][label]" value="{{ $row['label'] }}" class="input input-sm flex-1" placeholder="Label biaya" maxlength="60">
                            <input name="variants[{{ $variant->id }}][costs][{{ $index }}][amount]" type="number" min="0" value="{{ $row['amount'] }}" class="input input-sm w-40 tnum" placeholder="Rp per porsi">
                            <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="card p-4">
            <div>
                <h2 class="text-base font-semibold text-espresso">Opsi menu untuk item ini</h2>
                <p class="text-[13px] text-ink-soft">Pilih opsi cepat yang muncul saat menu ini dipesan (mis. level gula, es, topping). Batasi ukuran bila perlu.</p>
            </div>
            <div class="mt-3 space-y-3">
                @forelse ($groups as $group)
                    @php
                        $link = $links->get($group->id);
                        $selectedVariants = collect($link?->variant_ids ?? [])->map(fn ($id) => (int) $id)->all();
                    @endphp
                    <div class="rounded-lg border border-line bg-paper p-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm font-medium text-espresso">
                                <input type="checkbox" name="groups[]" value="{{ $group->id }}" @checked($link) class="h-4 w-4 rounded border-walnut">
                                {{ $group->name }}
                                <span class="badge badge-neutral">{{ $group->selection === 'single' ? 'Satu pilihan' : 'Banyak pilihan' }}</span>
                                @if ($group->is_required)<span class="badge badge-warning">Wajib dipilih</span>@endif
                            </label>
                            @if ($item->variants->isNotEmpty())
                                <div class="w-full max-w-sm">
                                    <p class="mb-1 text-[11px] font-medium uppercase tracking-wide text-ink-soft">Batasi ukuran</p>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($item->variants as $variant)
                                            <label class="flex items-center gap-2 rounded-md border border-line bg-ivory px-2 py-1 text-[12px] text-espresso">
                                                <input type="checkbox" name="group_variants[{{ $group->id }}][]" value="{{ $variant->id }}" @checked(in_array((int) $variant->id, $selectedVariants, true)) class="h-4 w-4 rounded border-walnut">
                                                {{ $variant->name }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="mt-1 text-[11px] text-ink-soft">Kosongkan agar berlaku untuk semua ukuran.</p>
                                </div>
                            @else
                                <p class="text-[12px] text-ink-soft">Berlaku untuk semua ukuran.</p>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-ink-soft">Belum ada pilihan tambahan.</p>
                @endforelse
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary">Simpan resep dan pilihan tambahan</button>
        </div>
    </form>

    <template id="ingredient-row-template">
        <div class="flex flex-wrap gap-2">
            <select name="__PREFIX__[__INDEX__][ingredient_id]" class="input input-sm flex-1">
                <option value="">Pilih bahan</option>
                @foreach ($ingredients as $ingredient)
                    <option value="{{ $ingredient->id }}">{{ $ingredient->name }} ({{ $ingredient->base_unit }})</option>
                @endforeach
            </select>
            <input name="__PREFIX__[__INDEX__][qty]" type="number" min="0" class="input input-sm w-32 tnum" placeholder="Qty">
            <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
        </div>
    </template>

    <template id="cost-row-template">
        <div class="flex flex-wrap gap-2">
            <input name="__PREFIX__[__INDEX__][label]" class="input input-sm flex-1" placeholder="Label biaya" maxlength="60">
            <input name="__PREFIX__[__INDEX__][amount]" type="number" min="0" class="input input-sm w-40 tnum" placeholder="Rp per porsi">
            <button type="button" data-remove-row class="btn btn-danger btn-sm">Hapus</button>
        </div>
    </template>
@endsection

@push('scripts')
    @vite('resources/js/recipe.js')
@endpush
