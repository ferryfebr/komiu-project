<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DiscountService
{
    /**
     * Ambil pengaturan diskon dari payload. Bila payload tidak menyentuh
     * field diskon, pengaturan order yang sudah ada dipertahankan.
     *
     * @return array{type:?string, value:int, reason:?string, by:?int}
     */
    public function extract(array $payload, ?Order $existing, User $user): array
    {
        $touched = array_key_exists('discount_type', $payload) || array_key_exists('discount_value', $payload);

        if (! $touched) {
            return [
                'type' => $existing?->discount_type,
                'value' => (int) ($existing?->discount_value ?? 0),
                'reason' => $existing?->discount_reason,
                'by' => $existing?->discount_by,
            ];
        }

        $type = $payload['discount_type'] ?? null;
        $value = (int) ($payload['discount_value'] ?? 0);
        $reason = trim((string) ($payload['discount_reason'] ?? ''));

        if (blank($type) || $value <= 0) {
            return ['type' => null, 'value' => 0, 'reason' => null, 'by' => null];
        }

        if (! $user->hasPermission('discount.apply')) {
            abort(403, 'Hanya owner atau SPV yang dapat memberi diskon.');
        }

        if (! in_array($type, ['percent', 'nominal'], true)) {
            throw ValidationException::withMessages(['discount_type' => 'Tipe diskon tidak valid.']);
        }

        if ($type === 'percent' && $value > 100) {
            throw ValidationException::withMessages(['discount_value' => 'Diskon persen maksimal 100%.']);
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['discount_reason' => 'Keterangan diskon wajib diisi.']);
        }

        return [
            'type' => $type,
            'value' => $value,
            'reason' => mb_substr($reason, 0, 120),
            'by' => $user->id,
        ];
    }

    /**
     * @param  array{type:?string, value:int, reason:?string, by:?int}  $settings
     */
    public function amount(array $settings, int $subtotal): int
    {
        $type = $settings['type'] ?? null;
        $value = (int) ($settings['value'] ?? 0);

        if (! $type || $value <= 0 || $subtotal <= 0) {
            return 0;
        }

        if ($type === 'percent') {
            return min($subtotal, (int) round($subtotal * min(100, $value) / 100));
        }

        return min($subtotal, $value);
    }

    /**
     * Kolom-kolom order yang perlu diisi setelah diskon dihitung.
     *
     * @param  array{type:?string, value:int, reason:?string, by:?int}  $settings
     * @return array<string, mixed>
     */
    public function orderAttributes(array $settings, int $subtotal): array
    {
        $amount = $this->amount($settings, $subtotal);

        return [
            'subtotal' => $subtotal,
            'discount_type' => $amount > 0 ? $settings['type'] : null,
            'discount_value' => $amount > 0 ? $settings['value'] : null,
            'discount_amount' => $amount,
            'discount_reason' => $amount > 0 ? $settings['reason'] : null,
            'discount_by' => $amount > 0 ? $settings['by'] : null,
            'total' => max(0, $subtotal - $amount),
        ];
    }
}
