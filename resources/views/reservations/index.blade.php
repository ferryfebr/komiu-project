@extends('layouts.app')

@section('title', 'Reservasi - Nara POS')

@section('content')
    @php
        $statusBadge = fn ($status) => match ($status) {
            'pending' => 'badge-warning',
            'confirmed' => 'badge-neutral',
            'seated' => 'badge-success',
            'completed' => 'badge-success',
            'cancelled' => 'badge-danger',
            default => 'badge-neutral',
        };
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Reservasi</h1>
            <p class="mt-1 text-sm text-ink-soft">Catat dan kelola reservasi meja pelanggan.</p>
        </div>
        <form method="GET" action="{{ route('reservations.index') }}" class="flex items-end gap-2">
            <div>
                <label class="label" for="date">Tanggal</label>
                <input id="date" name="date" type="date" value="{{ $date }}" class="input input-sm" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-[380px_minmax(0,1fr)]">
        <div class="card h-fit p-4">
            <h2 class="text-base font-semibold text-espresso">Reservasi baru</h2>
            <form method="POST" action="{{ route('reservations.store') }}" class="mt-3 space-y-2">
                @csrf
                <input name="customer_name" class="input input-sm" placeholder="Nama pelanggan" required maxlength="60">
                <div class="grid grid-cols-2 gap-2">
                    <input name="phone" class="input input-sm" placeholder="No. telepon" maxlength="25">
                    <input name="party_size" type="number" min="1" max="100" value="2" class="input input-sm tnum" placeholder="Jumlah orang" required>
                </div>
                <input name="reserved_at" type="datetime-local" value="{{ now()->addHour()->format('Y-m-d\TH:i') }}" class="input input-sm" required>
                <div class="grid grid-cols-2 gap-2">
                    <input name="table_label" class="input input-sm" placeholder="Meja (opsional)" maxlength="20">
                    <input name="note" class="input input-sm" placeholder="Catatan" maxlength="120">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-full">Tambah reservasi</button>
            </form>
        </div>

        <div class="min-w-0 space-y-4">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between bg-ivory px-4 py-3">
                    <h2 class="text-base font-semibold text-espresso">Jadwal {{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('d F Y') }}</h2>
                    <span class="badge badge-neutral">{{ $reservations->count() }} reservasi</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Jam</th>
                                <th>Pelanggan</th>
                                <th class="num">Orang</th>
                                <th>Meja</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($reservations as $reservation)
                                <tr>
                                    <td class="tnum font-medium">{{ $reservation->reserved_at->format('H:i') }}</td>
                                    <td>
                                        <p class="font-medium">{{ $reservation->customer_name }}</p>
                                        <p class="text-[12px] text-ink-soft">{{ $reservation->phone ?: '-' }}{{ $reservation->note ? ' - '.$reservation->note : '' }}</p>
                                    </td>
                                    <td class="num">{{ $reservation->party_size }}</td>
                                    <td class="text-ink-soft">{{ $reservation->table_label ?: '-' }}</td>
                                    <td>
                                        <span class="badge {{ $statusBadge($reservation->status) }}">{{ $reservation->statusLabel() }}</span>
                                    </td>
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('reservations.status', $reservation) }}" class="inline-flex items-center gap-1">
                                            @csrf
                                            <select name="status" class="input input-sm h-9 w-32">
                                                @foreach (['pending', 'confirmed', 'seated', 'completed', 'cancelled'] as $status)
                                                    <option value="{{ $status }}" @selected($reservation->status === $status)>{{ ucfirst($status) }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-secondary btn-sm">Ubah</button>
                                        </form>
                                        <form method="POST" action="{{ route('reservations.destroy', $reservation) }}" class="inline" onsubmit="return confirm('Hapus reservasi ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-10 text-center text-ink-soft">Belum ada reservasi pada tanggal ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card p-4">
                <h2 class="text-base font-semibold text-espresso">Akan datang</h2>
                <div class="mt-3 space-y-2">
                    @forelse ($upcoming as $reservation)
                        <div class="flex items-center justify-between rounded-lg border border-line px-3 py-2 text-sm">
                            <div>
                                <p class="font-medium text-espresso">{{ $reservation->customer_name }} ({{ $reservation->party_size }} orang)</p>
                                <p class="text-[12px] text-ink-soft">{{ $reservation->reserved_at->translatedFormat('d M Y H:i') }}{{ $reservation->table_label ? ' - Meja '.$reservation->table_label : '' }}</p>
                            </div>
                            <span class="badge {{ $statusBadge($reservation->status) }}">{{ $reservation->statusLabel() }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-ink-soft">Tidak ada reservasi mendatang.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
