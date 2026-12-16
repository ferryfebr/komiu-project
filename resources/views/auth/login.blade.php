@extends('layouts.guest')

@section('title', 'Masuk - Komiu Project')

@section('content')
    <div class="w-full max-w-[400px]">
        <div class="card p-6">
            <img src="{{ asset('komiu-logo.png') }}" alt="Komiu Project" class="mx-auto mb-5 h-16 w-auto">
            <h2 class="font-display text-2xl font-semibold text-espresso">Masuk ke Komiu Project</h2>
            <p class="mt-1 text-sm text-ink-soft">Gunakan akun yang diberikan admin.</p>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-lg bg-danger-bg px-3 py-2 text-sm text-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="label" for="username">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" class="input" autofocus autocomplete="username" placeholder="Masukkan username">
                </div>
                <div>
                    <label class="label" for="password">Password</label>
                    <input id="password" name="password" type="password" class="input" autocomplete="current-password" placeholder="Kata sandi">
                </div>
                <button type="submit" class="btn btn-primary w-full">Masuk</button>
            </form>
        </div>
    </div>
@endsection
