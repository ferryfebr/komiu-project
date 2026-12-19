@extends('layouts.guest')

@section('title', 'Akses Sistem - Komiu Project')

@section('content')
    <div class="w-full max-w-[400px]">
        <div class="card p-6 shadow-[0_30px_80px_-45px_rgba(47,91,255,0.6)]">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl border border-walnut/40 bg-walnut/15 text-caramel">
                <x-icon name="settings" :size="22" />
            </span>
            <h1 class="mt-4 font-display text-2xl font-semibold text-espresso">Akses Sistem</h1>
            <p class="mt-1 text-sm text-ink-soft">Khusus teknis. Area ini hanya untuk pemantauan storage, kuota, dan akun owner.</p>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-3 py-2 text-sm text-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.system.submit') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="label" for="username">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" class="input" autofocus autocomplete="username" placeholder="Username super admin" required>
                </div>
                <div>
                    <label class="label" for="password">Password</label>
                    <input id="password" name="password" type="password" class="input" autocomplete="current-password" placeholder="Kata sandi" required>
                </div>
                <button type="submit" class="btn btn-primary w-full">Masuk ke Sistem</button>
            </form>

            <div class="mt-5 text-center text-[13px]">
                <a href="{{ route('login') }}" class="font-medium text-ink-soft underline-offset-4 hover:text-white hover:underline">Kembali ke profil</a>
            </div>
        </div>
    </div>
@endsection
