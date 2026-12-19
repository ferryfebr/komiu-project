@extends('layouts.guest')

@section('title', 'Masuk - Komiu Project')

@section('content')
    <div class="w-full max-w-4xl">
        <div class="flex flex-col items-center text-center">
            <img src="{{ asset('komiu-logo.png') }}" alt="Komiu Project" class="h-16 w-auto drop-shadow-[0_12px_30px_rgba(47,91,255,0.45)]">
            <h1 class="mt-5 font-display text-3xl font-semibold tracking-tight text-espresso">Pilih profil Anda</h1>
            <p class="mt-2 text-sm text-ink-soft">Ketuk nama Anda lalu masukkan PIN 6 digit untuk mulai bekerja.</p>
        </div>

        @if ($errors->any())
            <div role="alert" class="mx-auto mt-5 max-w-md rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-center text-sm text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($profiles->isEmpty())
            <div class="card mx-auto mt-6 max-w-md p-6 text-center">
                <p class="text-sm text-ink-soft">Belum ada profil staff dengan PIN. Owner dapat membuat akun dan mengatur PIN lewat Manajemen akun.</p>
            </div>
        @else
            <div class="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($profiles as $profile)
                    <a href="{{ route('login.pin', $profile) }}"
                       class="group flex flex-col items-center rounded-2xl border border-line bg-paper/90 px-4 py-6 text-center shadow-[0_18px_50px_-35px_rgba(0,0,0,0.9)] transition active:scale-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel"
                       aria-label="Masuk sebagai {{ $profile->name }}">
                        <span class="flex h-20 w-20 items-center justify-center rounded-2xl bg-gradient-to-br from-walnut to-walnut-dark text-2xl font-bold text-white shadow-[0_12px_28px_-14px_rgba(47,91,255,0.95)]">
                            {{ strtoupper(mb_substr($profile->name, 0, 1)) }}
                        </span>
                        <span class="mt-4 line-clamp-2 text-sm font-semibold text-espresso">{{ $profile->name }}</span>
                        <span class="badge badge-neutral mt-2">{{ $profile->role?->label() }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a href="{{ route('login.owner') }}" class="btn btn-secondary w-full sm:w-auto">
                Akses Owner
            </a>
            <a href="{{ route('login.system') }}" class="text-[13px] font-medium text-ink-soft underline-offset-4 transition hover:text-white hover:underline">
                Akses Sistem
            </a>
        </div>
        <p class="mt-4 text-center text-[12px] text-ink-soft/70">Owner memakai username, password, dan PIN 6 digit. Staff cukup memilih profil dan memasukkan PIN.</p>
    </div>
@endsection
