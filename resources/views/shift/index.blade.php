@extends('layouts.app')

@section('title', 'Shift - Nara POS')

@section('content')
    <div>
        <h1 class="font-display text-[28px] font-semibold text-espresso">Shift</h1>
        <p class="mt-1 text-sm text-ink-soft">Buka dan tutup shift dengan rekap kas otomatis.</p>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-2">
        <div class="card p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-espresso">Shift aktif</h2>
                @if ($active)
                    <span class="badge badge-success"><x-icon name="check" :size="13" /> Berjalan</span>
                @else
                    <span class="badge badge-warning"><x-icon name="clock" :size="13" /> Belum dibuka</span>
                @endif
            </div>

            @if ($active)
                <div class="mt-4 space-y-2 rounded-lg bg-ivory p-3 text-sm">
                    <div class="flex justify-between"><span class="text-ink-soft">Kasir</span><span class="font-medium">{{ auth()->user()->name }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-soft">Dibuka</span><span class="tnum">{{ $active->opened_at->format('d/m/Y H:i') }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-soft">Modal awal</span><span class="tnum">Rp{{ number_format($active->opening_cash, 0, ',', '.') }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-soft">Tunai masuk</span><span class="tnum">Rp{{ number_format($cashIn, 0, ',', '.') }}</span></div>
                    <div class="flex justify-between border-t border-line pt-2 text-base font-semibold"><span>Kas seharusnya</span><span class="tnum">Rp{{ number_format($active->opening_cash + $cashIn, 0, ',', '.') }}</span></div>
                </div>

                <form method="POST" action="{{ route('shift.close') }}" class="mt-4 space-y-2">
                    @csrf
                    <label class="label" for="closing_cash">Uang tunai dihitung</label>
                    <input id="closing_cash" name="closing_cash" type="text" inputmode="numeric" data-rupiah class="input tnum" placeholder="0" required>
                    <button type="submit" class="btn btn-primary w-full">Tutup shift</button>
                </form>
            @else
                <div class="mt-4 flex items-start gap-2 rounded-lg bg-warning-bg px-3 py-2.5 text-sm text-warning" role="alert">
                    <x-icon name="alert" :size="18" class="mt-0.5 shrink-0" />
                    <p>
                        <span class="font-semibold">Shift belum dibuka.</span>
                        Buka shift dulu untuk mengakses Kasir. Halaman kasir tidak bisa digunakan untuk transaksi sebelum shift dibuka.
                    </p>
                </div>
                <p class="mt-3 text-sm text-ink-soft">Buka shift dengan modal awal untuk mulai menerima pesanan.</p>
                <form method="POST" action="{{ route('shift.open') }}" class="mt-4 space-y-2">
                    @csrf
                    <label class="label" for="opening_cash">Modal awal</label>
                    <input id="opening_cash" name="opening_cash" type="text" inputmode="numeric" data-rupiah class="input tnum" placeholder="0" required>
                    <button type="submit" class="btn btn-primary w-full">Buka shift</button>
                </form>
            @endif
        </div>

        <div class="card p-5">
            <h2 class="text-base font-semibold text-espresso">Catatan rekap</h2>
            <ul class="mt-3 space-y-2 text-sm text-ink-soft">
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> Kas seharusnya = modal awal + pembayaran tunai pada shift ini.</li>
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> Selisih ditampilkan jelas saat tutup shift.</li>
                <li class="flex gap-2"><x-icon name="alert" :size="16" class="mt-0.5 text-warning" /> Shift tidak bisa ditutup bila masih ada order terbuka. Selesaikan dulu semua open bill.</li>
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> Satu shift aktif per akun.</li>
            </ul>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-semibold text-espresso">Riwayat shift</h2>
        <a href="{{ route('shift.export', request()->only('user_id')) }}" class="btn btn-secondary btn-sm">
            <x-icon name="copy" :size="15" /> Export Excel
        </a>
    </div>

    @if (auth()->user()->isOwner())
        <form method="GET" action="{{ route('shift.index') }}" class="mt-3 flex flex-wrap items-end gap-2">
            <div>
                <label class="label" for="history-kasir">Kasir</label>
                <select id="history-kasir" name="user_id" class="input input-sm w-auto">
                    <option value="">Semua kasir</option>
                    @foreach ($cashiers as $cashier)
                        <option value="{{ $cashier->id }}" @selected((string) request('user_id') === (string) $cashier->id)>{{ $cashier->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="search" :size="15" /> Tampilkan</button>
        </form>
    @endif

    <div class="card mt-3 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    @if (auth()->user()->isOwner())
                        <th>Kasir</th>
                    @endif
                    <th>Dibuka</th>
                    <th>Ditutup</th>
                    <th class="num">Modal</th>
                    <th class="num">Seharusnya</th>
                    <th class="num">Dihitung</th>
                    <th class="num">Selisih</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $shift)
                    <tr>
                        @if (auth()->user()->isOwner())
                            <td class="font-medium text-espresso">{{ $shift->user?->name ?? '-' }}</td>
                        @endif
                        <td class="text-ink-soft">{{ $shift->opened_at->format('d/m/Y H:i') }}</td>
                        <td class="text-ink-soft">{{ $shift->closed_at?->format('d/m/Y H:i') ?? 'Masih berjalan' }}</td>
                        <td class="num">Rp{{ number_format($shift->opening_cash, 0, ',', '.') }}</td>
                        <td class="num">Rp{{ number_format($shift->expected_cash ?? 0, 0, ',', '.') }}</td>
                        <td class="num">Rp{{ number_format($shift->closing_cash ?? 0, 0, ',', '.') }}</td>
                        <td class="num">
                            <span class="{{ ($shift->variance ?? 0) === 0 ? 'text-success' : 'text-danger' }} font-semibold">
                                Rp{{ number_format($shift->variance ?? 0, 0, ',', '.') }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ auth()->user()->isOwner() ? 7 : 6 }}" class="py-8 text-center text-ink-soft">Belum ada riwayat shift.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $history->links() }}
    </div>
@endsection
