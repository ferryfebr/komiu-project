<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Memverifikasi PIN 6 digit milik owner untuk aksi yang butuh persetujuan
 * (void setelah bayar, refund, ambil kas, belanja, dll).
 *
 * Owner tidak perlu logout dari perangkat staf: cukup memasukkan PIN di modal
 * persetujuan. Percobaan dibatasi dan setiap keberhasilan/kegagalan dicatat.
 */
class OwnerApprovalService
{
    public function verifyPin(string $pin, Request $request): User
    {
        if (! preg_match('/^\d{6}$/', $pin)) {
            throw ValidationException::withMessages(['pin' => 'PIN owner harus 6 digit angka.']);
        }

        $key = 'owner-approval:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'pin' => 'Terlalu banyak percobaan PIN owner. Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        $owners = User::query()
            ->where('role', Role::Owner->value)
            ->where('is_active', true)
            ->whereNotNull('pin_hash')
            ->orderBy('id')
            ->get();

        $approver = $owners->first(fn (User $owner) => $owner->verifyPin($pin));

        if (! $approver) {
            RateLimiter::hit($key, 60);
            ActivityLogger::log('owner_approval_failed', 'PIN owner salah saat persetujuan', null, [
                'requested_by' => $request->user()?->id,
                'ip' => $request->ip(),
            ]);

            throw ValidationException::withMessages(['pin' => 'PIN owner salah.']);
        }

        RateLimiter::clear($key);

        ActivityLogger::log('owner_approval_granted', 'Persetujuan owner diberikan', $approver, [
            'requested_by' => $request->user()?->id,
            'ip' => $request->ip(),
        ], $approver);

        return $approver;
    }
}
