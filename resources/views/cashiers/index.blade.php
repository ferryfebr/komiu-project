@extends('layouts.app')

@section('title', 'Manajemen akun - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Manajemen akun</h1>
            <p class="mt-1 text-sm text-ink-soft">
                @if ($canManageOwners)
                    Kelola akun owner (username, password, PIN 6 digit). Akun super admin tidak ditampilkan di daftar.
                @else
                    Kelola akun SPV, kasir, kitchen, dan bar yang bisa masuk ke sistem.
                @endif
            </p>
        </div>
        <span class="badge badge-neutral">{{ $accounts->count() }} akun</span>
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">
            <ul class="space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-5 grid gap-3 lg:grid-cols-2 xl:grid-cols-3">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Akun saya</h2>
            <p class="text-[13px] text-ink-soft">Hanya password dan PIN sendiri yang bisa diubah. Username dan peran tidak bisa diubah dari sini.</p>
            <div class="mt-3 space-y-1 rounded-lg bg-ivory px-3 py-2 text-sm">
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Nama</span><span class="font-medium text-espresso">{{ $self->name }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Username</span><span class="font-medium text-espresso">{{ $self->username }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Peran</span><span class="font-medium text-espresso">{{ $self->role?->label() ?? '-' }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-ink-soft">PIN</span><span class="font-medium text-espresso">{{ $self->hasPin() ? 'Sudah diatur' : 'Belum diatur' }}</span></div>
            </div>
            <form method="POST" action="{{ route('account.password') }}" class="mt-3 space-y-2">
                @csrf
                @method('PUT')
                <div>
                    <label class="label" for="current-password">Password lama</label>
                    <input id="current-password" name="current_password" type="password" class="input input-sm" required autocomplete="current-password">
                </div>
                <div>
                    <label class="label" for="new-password">Password baru</label>
                    <input id="new-password" name="password" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <div>
                    <label class="label" for="confirm-password">Ulangi password baru</label>
                    <input id="confirm-password" name="password_confirmation" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-full">Ganti password</button>
            </form>

            <details class="mt-3 rounded-lg border border-line bg-ivory p-3">
                <summary class="cursor-pointer text-sm font-semibold text-espresso">Ganti PIN 6 digit saya</summary>
                <form method="POST" action="{{ route('account.pin') }}" class="mt-3 space-y-2">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="label" for="pin-current-password">Password saat ini</label>
                        <input id="pin-current-password" name="current_password" type="password" class="input input-sm" required autocomplete="current-password">
                    </div>
                    <div>
                        <label class="label" for="self-pin">PIN baru (6 digit)</label>
                        <input id="self-pin" name="pin" type="password" class="input input-sm tracking-[0.3em]" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" placeholder="******">
                    </div>
                    <div>
                        <label class="label" for="self-pin-confirm">Ulangi PIN baru</label>
                        <input id="self-pin-confirm" name="pin_confirmation" type="password" class="input input-sm tracking-[0.3em]" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" placeholder="******">
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm w-full">Simpan PIN baru</button>
                </form>
            </details>
        </div>

        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">{{ $canManageOwners ? 'Tambah akun owner' : 'Tambah akun staff' }}</h2>
            <p class="text-[13px] text-ink-soft">Staff login dengan memilih profil lalu memasukkan PIN 6 digit. Owner login dengan username, password, dan PIN.</p>
            <form method="POST" action="{{ route('cashiers.store') }}" class="mt-3 grid grid-cols-2 gap-2">
                @csrf
                <div class="col-span-2">
                    <label class="label" for="new-name">Nama</label>
                    <input id="new-name" name="name" value="{{ old('name') }}" class="input input-sm" required maxlength="80">
                </div>
                <div>
                    <label class="label" for="new-username">Username</label>
                    <input id="new-username" name="username" value="{{ old('username') }}" class="input input-sm" required maxlength="50" autocomplete="off">
                </div>
                <div>
                    <label class="label" for="new-password">Password</label>
                    <input id="new-password" name="password" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <div>
                    <label class="label" for="new-pin">PIN 6 digit</label>
                    <input id="new-pin" name="pin" type="password" class="input input-sm tracking-[0.3em]" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" placeholder="******">
                </div>
                <div>
                    <label class="label" for="new-pin-confirm">Ulangi PIN</label>
                    <input id="new-pin-confirm" name="pin_confirmation" type="password" class="input input-sm tracking-[0.3em]" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" placeholder="******">
                </div>
                <div class="col-span-2">
                    <label class="label" for="new-role">Peran</label>
                    <select id="new-role" name="role" class="input input-sm" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="hidden" name="is_active" value="0">
                <label class="col-span-2 flex items-center gap-2 text-sm text-espresso">
                    <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-walnut">
                    Aktif (bisa login)
                </label>
                <button type="submit" class="btn btn-primary btn-sm col-span-2"><x-icon name="plus" :size="15" /> Tambah akun</button>
            </form>
        </div>

        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Catatan</h2>
            <ul class="mt-3 space-y-2 text-sm text-ink-soft">
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> Akun dengan riwayat transaksi tidak bisa dihapus, hanya dinonaktifkan.</li>
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> PIN 6 digit dipakai untuk login profil dan persetujuan owner.</li>
                <li class="flex gap-2"><x-icon name="alert" :size="16" class="mt-0.5 text-warning" /> Password & PIN baru opsional saat edit; kosongkan bila tidak diubah.</li>
                <li class="flex gap-2"><x-icon name="alert" :size="16" class="mt-0.5 text-warning" /> Owner hanya bisa mengganti password/PIN sendiri; akun owner dibuat oleh super admin.</li>
            </ul>
        </div>
    </div>

    <div class="card mt-4 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>Peran</th>
                    <th>PIN</th>
                    <th>Status</th>
                    <th>Login terakhir</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td class="font-medium text-espresso">{{ $account->name }}</td>
                        <td class="text-ink-soft">{{ $account->username }}</td>
                        <td><span class="badge badge-neutral">{{ $account->role?->label() ?? '-' }}</span></td>
                        <td>
                            @if ($account->hasPin())
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Aktif</span>
                            @else
                                <span class="badge badge-warning"><x-icon name="alert" :size="13" /> Belum diatur</span>
                            @endif
                        </td>
                        <td>
                            @if ($account->is_active)
                                <span class="badge badge-success"><x-icon name="check" :size="13" /> Aktif</span>
                            @else
                                <span class="badge badge-danger"><x-icon name="ban" :size="13" /> Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-ink-soft">{{ $account->last_login_at?->format('d/m/Y H:i') ?? '-' }}</td>
                        <td class="text-right">
                            <details class="inline-block text-left align-top">
                                <summary class="btn btn-secondary btn-sm inline-flex cursor-pointer">Edit</summary>
                                <form method="POST" action="{{ route('cashiers.update', $account) }}" class="mt-2 w-72 space-y-2 rounded-lg border border-line bg-ivory p-3">
                                    @csrf
                                    @method('PUT')
                                    <input name="name" value="{{ $account->name }}" class="input input-sm" required maxlength="80" aria-label="Nama">
                                    <input name="username" value="{{ $account->username }}" class="input input-sm" required maxlength="50" aria-label="Username">
                                    <select name="role" class="input input-sm" required aria-label="Peran">
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->value }}" @selected($account->role === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <input name="password" type="password" class="input input-sm" placeholder="Password baru (opsional)" minlength="8" maxlength="72" autocomplete="new-password">
                                    <input name="pin" type="password" class="input input-sm tracking-[0.3em]" placeholder="PIN baru 6 digit (opsional)" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off">
                                    <input name="pin_confirmation" type="password" class="input input-sm tracking-[0.3em]" placeholder="Ulangi PIN baru" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off">
                                    <input type="hidden" name="is_active" value="0">
                                    <label class="flex items-center gap-2 text-sm text-espresso">
                                        <input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="h-4 w-4 rounded border-walnut">
                                        Aktif
                                    </label>
                                    <button type="submit" class="btn btn-primary btn-sm w-full">Simpan perubahan</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('cashiers.toggle', $account) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm">{{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            <form method="POST" action="{{ route('cashiers.destroy', $account) }}" class="inline" onsubmit="return confirm('Hapus akun ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-ink-soft">Belum ada akun.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
