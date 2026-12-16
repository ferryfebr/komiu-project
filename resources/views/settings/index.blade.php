@extends('layouts.app')

@section('title', 'Pengaturan - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Pengaturan</h1>
            <p class="mt-1 text-sm text-ink-soft">Kelola pengaturan pembayaran dan tampilan kasir.</p>
        </div>
    </div>

    <div class="card mt-5 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-espresso">Gambar QRIS</h2>
                <p class="mt-1 text-[13px] text-ink-soft">Unggah gambar QRIS yang akan muncul saat kasir memilih pembayaran QRIS.</p>
            </div>
            @if ($qrisImage)
                <form method="POST" action="{{ route('settings.qris.destroy') }}" onsubmit="return confirm('Hapus gambar QRIS?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Hapus gambar</button>
                </form>
            @endif
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-[200px_1fr] sm:items-start">
            <div class="flex min-h-[160px] items-center justify-center rounded-lg border border-dashed border-line bg-ivory p-3">
                @if ($qrisImage)
                    <img src="{{ $qrisImage }}" alt="Gambar QRIS" class="max-h-48 w-auto object-contain">
                @else
                    <p class="text-center text-[13px] text-ink-soft">Belum ada gambar QRIS.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('settings.qris') }}" enctype="multipart/form-data" class="space-y-2">
                @csrf
                <label class="label" for="qris_image">File gambar</label>
                <input id="qris_image" name="qris_image" type="file" accept="image/png,image/jpeg,image/webp" class="input" required>
                @error('qris_image')
                    <p class="text-[13px] text-danger">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn btn-primary btn-sm">Simpan gambar QRIS</button>
                <p class="text-[12px] text-ink-soft">Format PNG, JPG, atau WebP. Maksimal 2 MB. Mengunggah file baru akan mengganti gambar lama.</p>
            </form>
        </div>
    </div>
@endsection
