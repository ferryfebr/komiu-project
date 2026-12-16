@extends('layouts.app')

@section('title', 'Log aktivitas - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Log aktivitas</h1>
            <p class="mt-1 text-sm text-ink-soft">Jejak aksi penting: login, pesanan, pembatalan, cetak ulang, perubahan menu, dan lainnya.</p>
        </div>
        <a href="{{ route('activity.export', request()->query()) }}" class="btn btn-secondary btn-sm">
            <x-icon name="copy" :size="15" /> Export Excel
        </a>
    </div>

    <div class="card mt-4 p-4">
        <form method="GxT" action="{{ route('activity.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label class="label" for="action">Jenis aksi</label>
                <select id="action" name="action" class="input input-sm">
                    <option value="">Semua</option>
                    @foreach ($actionOptions as $action => $label)
                        <option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="user_id">Pengguna</label>
                <select id="user_id" name="user_id" class="input input-sm">
                    <option value="">Semua</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) $filters['user_id'] === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="from">Dari</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="input input-sm">
            </div>
            <div>
                <label class="label" for="to">Sampai</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="input input-sm">
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn btn-secondary btn-sm w-full"><x-icon name="search" :size="15" /> Terapkan</button>
            </div>
        </form>
    </div>

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                    <th>Keterangan</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="tnum whitespace-nowrap text-ink-soft">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                        <td>
                            <span class="badge badge-{{ $log->tone() }}">{{ $log->actionLabel() }}</span>
                        </td>
                        <td>{{ $log->description }}</td>
                        <td class="tnum text-ink-soft">{{ $log->ip ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10 text-center text-ink-soft">Belum ada aktivitas tercatat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $logs->links() }}
    </div>
@endsection
