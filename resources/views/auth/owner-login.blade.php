@extends('layouts.guest')

@section('title', 'Akses Owner - Komiu Project')

@section('content')
    <div class="w-full max-w-[400px]">
        <div class="card p-6 shadow-[0_30px_80px_-45px_rgba(47,91,255,0.75)]">
            <img src="{{ asset('komiu-logo.png') }}" alt="Komiu Project" class="mb-4 h-14 w-auto drop-shadow-[0_12px_30px_rgba(47,91,255,0.4)]">
            <h1 class="font-display text-2xl font-semibold text-espresso">Akses Owner</h1>
            <p class="mt-1 text-sm text-ink-soft">Akun owner tidak ditampilkan di daftar profil. Masukkan username, password, dan PIN 6 digit Anda.</p>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-3 py-2 text-sm text-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.owner.submit') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="label" for="username">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" class="input" autofocus autocomplete="username" placeholder="Username owner" required>
                </div>
                <div>
                    <label class="label" for="password">Password</label>
                    <input id="password" name="password" type="password" class="input" autocomplete="current-password" placeholder="Kata sandi" required>
                </div>
                <div>
                    <label class="label" for="pin">PIN 6 digit</label>
                    <input id="pin" name="pin" type="password" class="input tracking-[0.35em]" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" placeholder="******" required>
                    @error('pin')
                        <p class="mt-1 text-[12px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="btn btn-primary w-full">Masuk sebagai Owner</button>
            </form>

            <div class="mt-5 flex items-center justify-between text-[13px]">
                <a href="{{ route('login') }}" class="font-medium text-ink-soft underline-offset-4 hover:text-white hover:underline">Kembali ke profil</a>
                <a href="{{ route('login.system') }}" class="text-ink-soft/80 underline-offset-4 hover:text-white hover:underline">Akses Sistem</a>
            </div>
        </div>
    </div>
@endsection
