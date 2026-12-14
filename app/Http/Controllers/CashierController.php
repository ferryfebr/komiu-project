<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashierController extends Controller
{
    public function index(): View
    {
        $cashiers = User::where('role', 'kasir')->orderBy('name')->get();
        $owner = auth()->user();

        return view('cashiers.index', compact('cashiers', 'owner'));
    }

    public function updateOwner(Request $request): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->isOwner(), 403);

        $data = $request->validate([
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($owner->id)],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
        ], $this->messages());

        $owner->username = $data['username'];

        if (filled($data['password'] ?? null)) {
            $owner->password = Hash::make($data['password']);
        }

        $owner->save();

        ActivityLogger::log('owner_account_updated', 'Akun owner diperbarui', $owner);

        return back()->with('success', 'Akun owner diperbarui.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        $cashier = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'role' => 'kasir',
            'is_active' => $request->boolean('is_active'),
        ]);

        ActivityLogger::log('cashier_created', 'Akun kasir '.$cashier->name.' dibuat', $cashier);

        return back()->with('success', 'Akun kasir dibuat.');
    }

    public function update(Request $request, User $cashier): RedirectResponse
    {
        $this->ensureKasir($cashier);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($cashier->id)],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        $cashier->name = $data['name'];
        $cashier->username = $data['username'];
        $cashier->is_active = $request->boolean('is_active');

        if (filled($data['password'] ?? null)) {
            $cashier->password = Hash::make($data['password']);
        }

        $cashier->save();

        ActivityLogger::log('cashier_updated', 'Akun kasir '.$cashier->name.' diperbarui', $cashier);

        return back()->with('success', 'Akun kasir diperbarui.');
    }

    public function toggle(User $cashier): RedirectResponse
    {
        $this->ensureKasir($cashier);

        $cashier->update(['is_active' => ! $cashier->is_active]);

        ActivityLogger::log('cashier_toggled', 'Status akun '.$cashier->name.' diubah', $cashier);

        return back()->with('success', 'Status akun diperbarui.');
    }

    public function destroy(User $cashier): RedirectResponse
    {
        $this->ensureKasir($cashier);

        if ($cashier->orders()->exists() || $cashier->shifts()->exists()) {
            return back()->withErrors([
                'cashier' => 'Akun '.$cashier->name.' punya riwayat transaksi/shift. Nonaktifkan saja, jangan dihapus.',
            ]);
        }

        $name = $cashier->name;
        $cashier->delete();

        ActivityLogger::log('cashier_deleted', 'Akun kasir '.$name.' dihapus', $cashier);

        return back()->with('success', 'Akun kasir dihapus.');
    }

    private function ensureKasir(User $user): void
    {
        abort_unless($user->role === 'kasir', 404);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama maksimal 80 karakter.',
            'username.required' => 'Username wajib diisi.',
            'username.max' => 'Username maksimal 50 karakter.',
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, strip, dan garis bawah.',
            'username.unique' => 'Username sudah dipakai akun lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.max' => 'Password maksimal 72 karakter.',
        ];
    }
}
