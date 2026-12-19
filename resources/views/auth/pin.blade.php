@extends('layouts.guest')

@section('title', 'Masukkan PIN - '.$profile->name)

@section('content')
    <div class="w-full max-w-sm">
        <div class="flex flex-col items-center text-center">
            <span class="flex h-20 w-20 items-center justify-center rounded-2xl bg-gradient-to-br from-walnut to-walnut-dark text-2xl font-bold text-white shadow-[0_12px_28px_-14px_rgba(47,91,255,0.95)]">
                {{ strtoupper(mb_substr($profile->name, 0, 1)) }}
            </span>
            <h1 class="mt-4 text-xl font-semibold text-espresso">{{ $profile->name }}</h1>
            <span class="badge badge-neutral mt-2">{{ $profile->role?->label() }}</span>
            <p class="mt-3 text-sm text-ink-soft">Masukkan PIN 6 digit</p>
        </div>

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-danger/30 bg-danger-bg px-4 py-3 text-center text-sm text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.pin.submit') }}" id="pin-form" class="mt-5">
            @csrf
            <input type="hidden" name="user_id" value="{{ $profile->id }}">
            <input type="password" name="pin" id="pin-input" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" class="sr-only" autofocus aria-label="PIN 6 digit">

            <div class="flex justify-center gap-2" id="pin-dots" aria-hidden="true">
                @for ($i = 0; $i < 6; $i++)
                    <span data-pin-slot class="flex h-13 w-11 items-center justify-center rounded-xl border-[1.5px] border-line bg-ivory text-2xl font-semibold text-white"></span>
                @endfor
            </div>

            <div class="mt-6 grid grid-cols-3 gap-2.5" id="pin-keypad">
                @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                    <button type="button" data-pin-key="{{ $digit }}" class="h-16 rounded-xl border border-line bg-paper text-xl font-semibold text-espresso active:border-walnut active:bg-walnut/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel">{{ $digit }}</button>
                @endforeach
                <button type="button" data-pin-clear class="h-16 rounded-xl border border-line bg-ivory text-[13px] font-medium text-ink-soft active:bg-sand focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel">Hapus</button>
                <button type="button" data-pin-key="0" class="h-16 rounded-xl border border-line bg-paper text-xl font-semibold text-espresso active:border-walnut active:bg-walnut/15 focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel">0</button>
                <button type="button" data-pin-back class="flex h-16 items-center justify-center rounded-xl border border-line bg-ivory text-ink-soft active:bg-sand focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel" aria-label="Hapus satu digit">
                    <x-icon name="x" :size="18" />
                </button>
            </div>
        </form>

        <div class="mt-6 text-center">
            <a href="{{ route('login') }}" class="text-sm font-medium text-ink-soft underline-offset-4 hover:text-white hover:underline">Bukan Anda? Kembali pilih profil</a>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.getElementById('pin-form');
            const input = document.getElementById('pin-input');
            const slots = [...document.querySelectorAll('[data-pin-slot]')];
            const max = 6;

            const render = () => {
                const value = String(input.value || '').replace(/\D/g, '').slice(0, max);
                input.value = value;
                slots.forEach((slot, index) => {
                    slot.textContent = index < value.length ? '*' : '';
                    slot.classList.toggle('border-walnut', index === value.length);
                    slot.classList.toggle('bg-gold-soft', index < value.length);
                });
            };

            const append = (digit) => {
                if (input.value.length >= max) return;
                input.value += digit;
                render();
                if (input.value.length === max) {
                    window.setTimeout(() => form.requestSubmit(), 120);
                }
            };

            const backspace = () => {
                input.value = input.value.slice(0, -1);
                render();
            };

            document.querySelectorAll('[data-pin-key]').forEach((button) => {
                button.addEventListener('click', () => append(button.dataset.pinKey));
            });
            document.querySelector('[data-pin-back]')?.addEventListener('click', backspace);
            document.querySelector('[data-pin-clear]')?.addEventListener('click', () => { input.value = ''; render(); });

            document.addEventListener('keydown', (event) => {
                if (/^\d$/.test(event.key)) { append(event.key); }
                if (event.key === 'Backspace') { backspace(); }
            });

            render();
            input.focus({ preventScroll: true });
        })();
    </script>
@endpush
