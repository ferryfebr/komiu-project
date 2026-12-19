<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        return redirect($this->homeUrl($request->user()));
    }

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($this->homeUrl(Auth::user()));
        }

        $profiles = User::query()
            ->where('is_active', true)
            ->whereIn('role', Role::profileValues())
            ->whereNotNull('pin_hash')
            ->orderByRaw("CASE role WHEN 'spv' THEN 1 WHEN 'kasir' THEN 2 WHEN 'kitchen' THEN 3 WHEN 'bar' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get();

        return view('auth.login', compact('profiles'));
    }

    public function showPin(User $user): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($this->homeUrl(Auth::user()));
        }

        if (! $user->is_active || ! $user->usesProfilePin() || ! $user->hasPin()) {
            return redirect()->route('login')
                ->withErrors(['pin' => 'Profil tidak tersedia atau PIN belum diatur.']);
        }

        return view('auth.pin', ['profile' => $user]);
    }

    public function loginWithPin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'pin' => ['required', 'digits:6'],
        ], [
            'pin.required' => 'PIN wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
            'user_id.required' => 'Pilih profil terlebih dahulu.',
        ]);

        $user = User::find($data['user_id']);

        if (! $user || ! $user->usesProfilePin() || ! $user->is_active || ! $user->hasPin()) {
            ActivityLogger::log('login_failed', 'Login PIN gagal untuk profil tidak valid', null, ['user_id' => $data['user_id']]);

            throw ValidationException::withMessages(['pin' => 'PIN salah.']);
        }

        $key = 'login-pin:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'pin' => 'Terlalu banyak percobaan. Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        if (! $user->verifyPin($data['pin'])) {
            RateLimiter::hit($key, 60);
            ActivityLogger::log('login_failed', 'Login PIN gagal untuk '.$user->username, $user, ['username' => $user->username]);

            throw ValidationException::withMessages(['pin' => 'PIN salah.']);
        }

        RateLimiter::clear($key);

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        ActivityLogger::log('login', 'Masuk sebagai '.$user->name, $user, [], $user);

        return redirect()->intended($this->homeUrl($user));
    }

    public function showOwnerLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($this->homeUrl(Auth::user()));
        }

        return view('auth.owner-login');
    }

    public function ownerLogin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'pin' => ['required', 'digits:6'],
        ], [
            'pin.required' => 'PIN owner wajib diisi.',
            'pin.digits' => 'PIN owner harus 6 digit angka.',
        ]);

        $key = 'owner-login:'.mb_strtolower($data['username']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'username' => 'Terlalu banyak percobaan. Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        $user = User::where('username', $data['username'])->first();

        $valid = $user
            && $user->isOwner()
            && $user->is_active
            && Hash::check($data['password'], $user->password)
            && $user->verifyPin($data['pin']);

        if (! $valid) {
            RateLimiter::hit($key, 60);
            ActivityLogger::log('login_failed', 'Login owner gagal untuk username '.$data['username'], null, ['username' => $data['username']]);

            throw ValidationException::withMessages([
                'username' => 'Username, password, atau PIN owner salah.',
            ]);
        }

        RateLimiter::clear($key);

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        ActivityLogger::log('login', 'Masuk sebagai '.$user->name.' (Owner)', $user, [], $user);

        return redirect()->intended($this->homeUrl($user));
    }

    public function showSystemLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($this->homeUrl(Auth::user()));
        }

        return view('auth.system-login');
    }

    public function systemLogin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        $key = 'system-login:'.mb_strtolower($data['username']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'username' => 'Terlalu banyak percobaan. Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        $user = User::where('username', $data['username'])->first();

        $valid = $user
            && $user->isSuperAdmin()
            && $user->is_active
            && Hash::check($data['password'], $user->password);

        if (! $valid) {
            RateLimiter::hit($key, 60);
            ActivityLogger::log('login_failed', 'Login sistem gagal untuk username '.$data['username'], null, ['username' => $data['username']]);

            throw ValidationException::withMessages([
                'username' => 'Username atau password salah.',
            ]);
        }

        RateLimiter::clear($key);

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        ActivityLogger::log('login', 'Masuk sebagai '.$user->name.' (Super Admin)', $user, [], $user);

        return redirect()->intended($this->homeUrl($user));
    }

    public function logout(Request $request): RedirectResponse
    {
        ActivityLogger::log('logout', 'Keluar dari sistem');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function homeUrl(User $user): string
    {
        return match ($user->role) {
            Role::SuperAdmin => route('storage.index'),
            Role::Owner, Role::Spv => route('dashboard'),
            Role::Kasir => route('pos.index'),
            Role::Kitchen, Role::Bar => route('inventory.index'),
            default => route('login'),
        };
    }
}
