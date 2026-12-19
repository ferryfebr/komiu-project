<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Rules\SecurePin;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashierController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        $canManageOwners = $actor->hasPermission('users.manage_owner');
        $roles = $this->managedRoles($actor);

        $accounts = User::whereIn('role', array_map(fn (Role $role) => $role->value, $roles))
            ->orderBy('name')
            ->get();

        return view('cashiers.index', [
            'accounts' => $accounts,
            'self' => $actor,
            'canManageOwners' => $canManageOwners,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $roles = $this->managedRoles($request->user());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'pin' => ['required', 'digits:6', 'confirmed', new SecurePin],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $roles))],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        $account = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'pin_hash' => Hash::make($data['pin']),
            'role' => $data['role'],
            'is_active' => $request->boolean('is_active'),
        ]);

        ActivityLogger::log('account_created', 'Akun '.$account->name.' ('.$account->role->label().') dibuat', $account);

        return back()->with('success', 'Akun dibuat.');
    }

    public function update(Request $request, User $account): RedirectResponse
    {
        $actor = $request->user();
        $this->ensureManageable($actor, $account);

        $roles = $this->managedRoles($actor);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($account->id)],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'pin' => ['nullable', 'digits:6', new SecurePin],
            'pin_confirmation' => ['nullable', 'required_with:pin', 'same:pin'],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $roles))],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        $account->name = $data['name'];
        $account->username = $data['username'];
        $account->role = $data['role'];
        $account->is_active = $request->boolean('is_active');

        if (filled($data['password'] ?? null)) {
            $account->password = Hash::make($data['password']);
        }

        if (filled($data['pin'] ?? null)) {
            $account->setPin($data['pin']);
        }

        $account->save();

        ActivityLogger::log('account_updated', 'Akun '.$account->name.' diperbarui', $account);

        return back()->with('success', 'Akun diperbarui.');
    }

    public function toggle(Request $request, User $account): RedirectResponse
    {
        $this->ensureManageable($request->user(), $account);

        $account->update(['is_active' => ! $account->is_active]);

        ActivityLogger::log('account_toggled', 'Status akun '.$account->name.' diubah', $account);

        return back()->with('success', 'Status akun diperbarui.');
    }

    public function destroy(Request $request, User $account): RedirectResponse
    {
        $this->ensureManageable($request->user(), $account);

        if ($account->orders()->exists() || $account->shifts()->exists()) {
            return back()->withErrors([
                'account' => 'Akun '.$account->name.' punya riwayat transaksi/shift. Nonaktifkan saja, jangan dihapus.',
            ]);
        }

        $name = $account->name;
        $account->delete();

        ActivityLogger::log('account_deleted', 'Akun '.$name.' dihapus', $account);

        return back()->with('success', 'Akun dihapus.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], $this->messages());

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Password lama tidak cocok.']);
        }

        $user->password = Hash::make($data['password']);
        $user->save();

        ActivityLogger::log('account_password_updated', 'Password akun sendiri diperbarui', $user);

        return back()->with('success', 'Password diperbarui.');
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'pin' => ['required', 'digits:6', 'confirmed', new SecurePin],
        ], $this->messages());

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Password lama tidak cocok.']);
        }

        $user->setPin($data['pin']);
        $user->save();

        ActivityLogger::log('account_pin_updated', 'PIN akun sendiri diperbarui', $user);

        return back()->with('success', 'PIN diperbarui.');
    }

    /**
     * @return array<int, Role>
     */
    private function managedRoles(User $actor): array
    {
        return $actor->hasPermission('users.manage_owner')
            ? [Role::Owner]
            : [Role::Spv, Role::Kasir, Role::Kitchen, Role::Bar];
    }

    private function ensureManageable(User $actor, User $target): void
    {
        abort_if($target->isSuperAdmin(), 404);

        $roles = $this->managedRoles($actor);

        abort_unless(in_array($target->role, $roles, true), 404);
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
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'pin.required' => 'PIN 6 digit wajib diisi.',
            'pin.digits' => 'PIN harus terdiri dari 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
            'pin_confirmation.required_with' => 'Ulangi PIN baru.',
            'pin_confirmation.same' => 'Konfirmasi PIN tidak cocok.',
            'current_password.required' => 'Password lama wajib diisi.',
            'role.required' => 'Peran wajib dipilih.',
            'role.in' => 'Peran tidak diizinkan.',
        ];
    }
}
