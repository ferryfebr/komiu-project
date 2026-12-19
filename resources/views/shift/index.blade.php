@extends('layouts.app')

@section('title', 'Shift - Komiu Project')

@section('content')
    <div>
        <h1 class="font-display text-[28px] font-semibold text-espresso">Shift</h1>
        <p class="mt-1 text-sm text-ink-soft">Buka dan tutup shift dengan rekap kas otomatis.</p>
    </div>

    @if ($blockingShift)
        <div class="mt-4 rounded-xl border-2 border-warning/50 bg-warning-bg p-4 text-sm text-warning" role="alert">
            <div class="flex items-start gap-2">
                <x-icon name="alert" :size="20" class="mt-0.5 shrink-0" />
                <div class="flex-1">
                    <p class="font-semibold text-espresso">Shift sedang dibuka oleh {{ $blockingShift->user?->name ?? 'pengguna lain' }}</p>
                    <p class="mt-1 leading-relaxed">
                        Shift ini dibuka {{ $blockingShift->opened_at->format('d/m/Y H:i') }} dan belum ditutup.
                        @if ($canViewAllShifts)
                            Sebagai {{ auth()->user()->role?->label() }}, Anda dapat menutup shift tersebut terlebih dahulu.
                        @else
                            Minta owner/SPV menutup shift tersebut sebelum Anda membuka shift baru.
                        @endif
                    </p>
                    @if ($canViewAllShifts)
                        <details class="mt-3 rounded-lg border border-line bg-paper p-3">
                            <summary class="cursor-pointer text-sm font-semibold text-espresso">Tutup shift {{ $blockingShift->user?->name ?? '' }}</summary>
                            <form method="POST" action="{{ route('shift.close.other', $blockingShift) }}" class="mt-2 flex flex-wrap items-end gap-2" onsubmit="return confirm('Tutup shift milik {{ $blockingShift->user?->name }}?')">
                                @csrf
                                <div class="min-w-[180px] flex-1">
                                    <label class="label" for="blocking-closing-cash">Uang tunai dihitung</label>
                                    <input id="blocking-closing-cash" name="closing_cash" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="0" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Tutup shift ini</button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        </div>
    @endif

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

    @if ($canViewAllShifts && $otherOpenShifts->isNotEmpty())
        <div class="card mt-4 overflow-hidden">
            <div class="border-b border-line px-4 py-3">
                <h2 class="text-base font-semibold text-espresso">Shift milik pengguna lain yang masih terbuka</h2>
                <p class="text-[12px] text-ink-soft">Owner/SPV dapat menutup shift ini bila kasir berhalangan.</p>
            </div>
            <div class="divide-y divide-line">
                @foreach ($otherOpenShifts as $openShift)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-espresso">{{ $openShift->user?->name ?? '-' }}</p>
                            <p class="text-[12px] text-ink-soft">Dibuka {{ $openShift->opened_at->format('d/m/Y H:i') }} · Modal Rp{{ number_format($openShift->opening_cash, 0, ',', '.') }}</p>
                        </div>
                        <details class="text-left">
                            <summary class="btn btn-secondary btn-sm cursor-pointer">Tutup shift</summary>
                            <form method="POST" action="{{ route('shift.close.other', $openShift) }}" class="mt-2 flex flex-wrap items-end gap-2 rounded-lg border border-line bg-ivory p-3" onsubmit="return confirm('Tutup shift milik {{ $openShift->user?->name }}?')">
                                @csrf
                                <div class="min-w-[160px]">
                                    <label class="label" for="other-closing-{{ $openShift->id }}">Uang tunai dihitung</label>
                                    <input id="other-closing-{{ $openShift->id }}" name="closing_cash" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="0" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                            </form>
                        </details>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-semibold text-espresso">Riwayat shift</h2>
        <a href="{{ route('shift.export', request()->only('user_id')) }}" class="btn btn-secondary btn-sm">
            <x-icon name="copy" :size="15" /> Export Excel
        </a>
    </div>

    @if ($canViewAllShifts)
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
                    @if ($canViewAllShifts)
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
                        @if ($canViewAllShifts)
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
                    <tr><td colspan="{{ $canViewAllShifts ? 7 : 6 }}" class="py-8 text-center text-ink-soft">Belum ada riwayat shift.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $history->links() }}
    </div>
@endsection
