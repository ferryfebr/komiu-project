@extends('layouts.app')

@section('title', 'Kas Harian - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[12px] font-semibold uppercase tracking-[0.2em] text-caramel">Keuangan</p>
            <h1 class="mt-1 font-display text-[28px] font-semibold text-espresso">Kas Harian</h1>
            <p class="mt-1 text-sm text-ink-soft">Penjualan tunai menambah kas. Refund selalu mengurangi kas hari ini. Ambil kas butuh persetujuan owner.</p>
        </div>
        @if ($canApprove)
            <a href="{{ route('cash.index', ['date' => now()->subDay()->toDateString()]) }}" class="btn btn-secondary btn-sm">Lihat kemarin</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">{{ $errors->first() }}</div>
    @endif

    <div class="mt-5 grid gap-4 lg:grid-cols-[minmax(0,1fr)_390px]">
        <div class="min-w-0 space-y-4">
            <div class="card overflow-hidden">
                <div class="bg-gradient-to-br from-walnut/25 via-paper to-paper p-5">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p class="text-[13px] font-medium text-ink-soft">Saldo {{ $account->name }}</p>
                            <p class="mt-1 text-[clamp(1.8rem,4vw,2.75rem)] font-bold leading-none tracking-tight text-espresso tnum">
                                Rp{{ number_format((int) $account->balance, 0, ',', '.') }}
                            </p>
                        </div>
                        <span class="badge badge-neutral">Diperbarui {{ now()->format('H:i') }}</span>
                    </div>
                    <div class="mt-4 grid gap-2 sm:grid-cols-3">
                        <div class="rounded-lg border border-line bg-paper/70 px-3 py-2">
                            <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Masuk hari ini</p>
                            <p class="tnum mt-0.5 font-semibold text-success">+Rp{{ number_format((int) $todayIn, 0, ',', '.') }}</p>
                        </div>
                        <div class="rounded-lg border border-line bg-paper/70 px-3 py-2">
                            <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Keluar hari ini</p>
                            <p class="tnum mt-0.5 font-semibold text-danger">-Rp{{ number_format((int) $todayOut, 0, ',', '.') }}</p>
                        </div>
                        <div class="rounded-lg border border-line bg-paper/70 px-3 py-2">
                            <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Menunggu approve</p>
                            <p class="tnum mt-0.5 font-semibold text-warning">Rp{{ number_format((int) $withdrawalTotal, 0, ',', '.') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
                    <div>
                        <h2 class="text-base font-semibold text-espresso">Riwayat kas</h2>
                        <p class="text-[12px] text-ink-soft">Catatan mutasi kas tidak bisa diedit atau dihapus.</p>
                    </div>
                    @if ($isFullViewer)
                        <form method="GET" action="{{ route('cash.index') }}" class="flex items-center gap-1.5">
                            <input type="date" name="date" value="{{ $date }}" class="input input-sm h-9 w-auto tnum" aria-label="Tanggal kas">
                            <button type="submit" class="btn btn-secondary btn-sm">Tampilkan</button>
                        </form>
                    @endif
                </div>

                @if (! $isFullViewer)
                    <div class="p-6 text-center text-sm text-ink-soft">
                        Buku kas lengkap hanya dapat dilihat owner/SPV. Anda tetap bisa mengajukan ambil kas di panel kanan.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Keterangan</th>
                                    <th>Kategori</th>
                                    <th class="num">Masuk</th>
                                    <th class="num">Keluar</th>
                                    <th class="num">Saldo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($transactions as $transaction)
                                    <tr>
                                        <td class="text-ink-soft">{{ $transaction->occurred_at?->format('d/m H:i') }}</td>
                                        <td>
                                            <p class="font-medium text-espresso">{{ $transaction->description ?: '-' }}</p>
                                            <p class="text-[12px] text-ink-soft">{{ $transaction->user?->name ?? 'Sistem' }}</p>
                                        </td>
                                        <td><span class="badge badge-neutral">{{ $transaction->category }}</span></td>
                                        <td class="num text-success">{{ $transaction->direction === 'in' ? 'Rp'.number_format($transaction->amount, 0, ',', '.') : '-' }}</td>
                                        <td class="num text-danger">{{ $transaction->direction === 'out' ? 'Rp'.number_format($transaction->amount, 0, ',', '.') : '-' }}</td>
                                        <td class="num font-semibold {{ $transaction->balance_after < 0 ? 'text-danger' : 'text-espresso' }}">Rp{{ number_format($transaction->balance_after, 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-8 text-center text-ink-soft">Belum ada mutasi kas pada tanggal ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Ambil uang kas</h2>
                <p class="text-[13px] text-ink-soft">Contoh: gaji karyawan, keperluan mendadak. Owner harus menyetujui.</p>
                <form method="POST" action="{{ route('cash.withdrawals.store') }}" class="mt-3 space-y-2">
                    @csrf
                    <div>
                        <label class="label" for="withdraw-amount">Nominal (Rp)</label>
                        <input id="withdraw-amount" name="amount" type="text" inputmode="numeric" data-rupiah class="input tnum" placeholder="0" required>
                    </div>
                    <div>
                        <label class="label" for="withdraw-reason">Keterangan</label>
                        <input id="withdraw-reason" name="reason" class="input" placeholder="Misal: gaji karyawan mingguan" required minlength="3" maxlength="160">
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Ajukan ambil kas</button>
                </form>
            </div>

            <div class="card p-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-espresso">Pengajuan ambil kas</h2>
                    <span class="badge badge-neutral">{{ $withdrawals->count() }}</span>
                </div>
                <div class="mt-3 space-y-2">
                    @forelse ($withdrawals as $withdrawal)
                        <div class="rounded-lg border border-line bg-ivory p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="tnum text-sm font-semibold text-espresso">Rp{{ number_format($withdrawal->amount, 0, ',', '.') }}</p>
                                    <p class="text-[12px] text-ink-soft">{{ $withdrawal->reason }}</p>
                                    <p class="mt-0.5 text-[11px] text-ink-soft">{{ $withdrawal->requester?->name ?? '-' }} - {{ $withdrawal->created_at?->format('d/m H:i') }}</p>
                                </div>
                                <span class="badge {{ $withdrawal->status === 'pending' ? 'badge-warning' : ($withdrawal->status === 'approved' ? 'badge-success' : 'badge-danger') }}">{{ $withdrawal->statusLabel() }}</span>
                            </div>
                            @if ($withdrawal->status === 'rejected' && $withdrawal->rejected_reason)
                                <p class="mt-1 text-[12px] text-danger">Ditolak: {{ $withdrawal->rejected_reason }}</p>
                            @endif
                            @if ($withdrawal->status === 'pending' && $canApprove)
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <form method="POST" action="{{ route('cash.withdrawals.approve', $withdrawal) }}" onsubmit="return confirm('Setujui ambil kas Rp{{ number_format($withdrawal->amount, 0, ',', '.') }}? Saldo kas akan berkurang.')">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm w-full">Setujui</button>
                                    </form>
                                    <details class="rounded-lg border border-line bg-paper p-1.5">
                                        <summary class="cursor-pointer text-center text-[13px] font-medium text-danger">Tolak</summary>
                                        <form method="POST" action="{{ route('cash.withdrawals.reject', $withdrawal) }}" class="mt-2 space-y-1.5">
                                            @csrf
                                            <input name="rejected_reason" class="input input-sm" placeholder="Alasan tolak" required minlength="3" maxlength="160">
                                            <button type="submit" class="btn btn-danger btn-sm w-full">Kirim</button>
                                        </form>
                                    </details>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-ink-soft">Belum ada pengajuan.</p>
                    @endforelse
                </div>
            </div>

            @if ($canRecord)
                <details class="card p-4">
                    <summary class="cursor-pointer text-base font-semibold text-espresso">Catat kas manual</summary>
                    <form method="POST" action="{{ route('cash.manual') }}" class="mt-3 space-y-2">
                        @csrf
                        <select name="direction" class="input input-sm" required>
                            <option value="in">Kas masuk</option>
                            <option value="out">Kas keluar</option>
                        </select>
                        <input name="amount" type="text" inputmode="numeric" data-rupiah class="input input-sm tnum" placeholder="Nominal Rp" required>
                        <input name="category" class="input input-sm" placeholder="Kategori (opsional)" maxlength="40">
                        <input name="description" class="input input-sm" placeholder="Keterangan wajib" required minlength="3" maxlength="160">
                        <button type="submit" class="btn btn-secondary btn-sm w-full">Simpan catatan kas</button>
                    </form>
                </details>
            @endif
        </div>
    </div>
@endsection
