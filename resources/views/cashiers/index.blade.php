@extends('layouts.app')

@section('title', 'Manajemen akun - Komiu Project')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="font-display text-[28px] font-semibold text-espresso">Manajemen akun</h1>
            <p class="mt-1 text-sm text-ink-soft">
                @if ($canManageOwners)
                    Kelola akun owner. Akun super admin tidak ditampilkan di daftar.
                @else
                    Kelola akun SPV dan kasir yang bisa masuk ke sistem.
                @endif
            </p>
        </div>
        <span class="badge badge-neutral">{{ $accounts->count() }} akun</span>
    </div>

    <div class="mt-5 grid gap-3 lg:grid-cols-2 xl:grid-cols-3">
        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">Akun saya</h2>
            <p class="text-[13px] text-ink-soft">Hanya password sendiri yang bisa diubah. Username dan peran tidak bisa diubah dari sini.</p>
            <div class="mt-3 space-y-1 rounded-lg bg-ivory px-3 py-2 text-sm">
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Nama</span><span class="font-medium text-espresso">{{ $self->name }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Username</span><span class="font-medium text-espresso">{{ $self->username }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-ink-soft">Peran</span><span class="font-medium text-espresso">{{ $self->role?->label() ?? '-' }}</span></div>
            </div>
            <form method="POST" action="{{ route('account.password') }}" class="mt-3 space-y-2">
                @csrf
                @method('PUT')
                <div>
                    <label class="label" for="current-password">Password lama</label>
                    <input id="current-password" name="current_password" type="password" class="input input-sm" required autocomplete="current-password">
                    @error('current_password')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="label" for="new-password">Password baru</label>
                    <input id="new-password" name="password" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                    @error('password')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="label" for="confirm-password">Ulangi password baru</label>
                    <input id="confirm-password" name="password_confirmation" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-full">Ganti password</button>
            </form>
        </div>

        <div class="card p-4">
            <h2 class="text-base font-semibold text-espresso">{{ $canManageOwners ? 'Tambah akun owner' : 'Tambah akun SPV / kasir' }}</h2>
            <p class="text-[13px] text-ink-soft">Akun baru bisa login setelah dibuat.</p>
            <form method="POST" action="{{ route('cashiers.store') }}" class="mt-3 grid grid-cols-2 gap-2">
                @csrf
                <div class="col-span-2">
                    <label class="label" for="new-name">Nama</label>
                    <input id="new-name" name="name" value="{{ old('name') }}" class="input input-sm" required maxlength="80">
                    @error('name')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="label" for="new-username">Username</label>
                    <input id="new-username" name="username" value="{{ old('username') }}" class="input input-sm" required maxlength="50" autocomplete="off">
                    @error('username')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label class="label" for="new-password">Password</label>
                    <input id="new-password" name="password" type="password" class="input input-sm" required minlength="8" maxlength="72" autocomplete="new-password">
                    @error('password')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="col-span-2">
                    <label class="label" for="new-role">Peran</label>
                    <select id="new-role" name="role" class="input input-sm" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    @error('role')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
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
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-success" /> Nonaktifkan akun untuk mencegah login.</li>
                <li class="flex gap-2"><x-icon name="alert" :size="16" class="mt-0.5 text-warning" /> Password baru opsional saat edit; kosongkan bila tidak diubah.</li>
                <li class="flex gap-2"><x-icon name="alert" :size="16" class="mt-0.5 text-warning" /> Owner hanya bisa mengganti password sendiri, tidak username atau peran.</li>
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
                                <form method="POST" action="{{ route('cashiers.update', $account) }}" class="mt-2 w-64 space-y-2 rounded-lg border border-line bg-ivory p-3">
                                    @csrf
                                    @method('PUT')
                                    <input name="name" value="{{ $account->name }}" class="input input-sm" required maxlength="80">
                                    <input name="username" value="{{ $account->username }}" class="input input-sm" required maxlength="50">
                                    <select name="role" class="input input-sm" required>
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->value }}" @selected($account->role === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <input name="password" type="password" class="input input-sm" placeholder="Password baru (opsional)" minlength="8" maxlength="72" autocomplete="new-password">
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
                    <tr><td colspan="6" class="py-8 text-center text-ink-soft">Belum ada akun.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
