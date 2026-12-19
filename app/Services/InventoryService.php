<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function recordUsage(Ingredient $ingredient, int $qty, User $user, string $category, ?string $note = null): IngredientMovement
    {
        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah pemakaian harus lebih dari 0.']);
        }

        if (! array_key_exists($category, IngredientMovement::USAGE_REASONS)) {
            throw ValidationException::withMessages(['usage_category' => 'Alasan pemakaian tidak valid.']);
        }

        return DB::transaction(function () use ($ingredient, $qty, $user, $category, $note) {
            $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);
            $locked->decrement('stock_qty', $qty);
            $locked->refresh();

            $note = trim((string) $note);

            return IngredientMovement::create([
                'ingredient_id' => $locked->id,
                'type' => 'use',
                'usage_category' => $category,
                'qty_delta' => -$qty,
                'stock_after' => $locked->stock_qty,
                'unit_cost_k' => $locked->avg_cost_k,
                'reason' => $note !== '' ? mb_substr($note, 0, 120) : IngredientMovement::usageLabel($category),
                'user_id' => $user->id,
            ]);
        });
    }

    public function reverseUsage(IngredientMovement $movement, User $user, ?string $note = null): IngredientMovement
    {
        if ($movement->type !== 'use') {
            throw ValidationException::withMessages(['movement' => 'Hanya catatan pemakaian yang bisa dikoreksi.']);
        }

        if (IngredientMovement::where('reversal_of_id', $movement->id)->exists()) {
            throw ValidationException::withMessages(['movement' => 'Pemakaian ini sudah dikoreksi.']);
        }

        return DB::transaction(function () use ($movement, $user, $note) {
            $locked = Ingredient::query()->lockForUpdate()->findOrFail($movement->ingredient_id);
            $qty = abs((int) $movement->qty_delta);
            $locked->increment('stock_qty', $qty);
            $locked->refresh();

            return IngredientMovement::create([
                'ingredient_id' => $locked->id,
                'type' => 'use_reversal',
                'usage_category' => $movement->usage_category,
                'qty_delta' => $qty,
                'stock_after' => $locked->stock_qty,
                'unit_cost_k' => $locked->avg_cost_k,
                'reason' => $note ? mb_substr(trim($note), 0, 120) : 'Koreksi pemakaian #'.$movement->id,
                'reversal_of_id' => $movement->id,
                'user_id' => $user->id,
            ]);
        });
    }

    /**
     * Terima barang dari pengajuan belanja yang sudah disetujui owner.
     * Tidak membuat transaksi kas. Stok dan moving average diperbarui.
     *
     * @param  array<int, array{received_qty?:int, received_cost?:int}>  $received  keyed by purchase_request_items.id
     */
    public function receivePurchase(PurchaseRequest $purchase, User $user, array $received): PurchaseRequest
    {
        return DB::transaction(function () use ($purchase, $user, $received) {
            $locked = PurchaseRequest::with('items')->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['purchase' => 'Hanya belanja yang sudah disetujui owner yang bisa diterima.']);
            }

            $receivedAny = false;

            foreach ($locked->items as $item) {
                $row = $received[$item->id] ?? [];
                $qty = max(0, (int) ($row['received_qty'] ?? 0));
                $cost = max(0, (int) ($row['received_cost'] ?? 0));

                if ($qty === 0) {
                    continue;
                }

                if ($cost <= 0) {
                    throw ValidationException::withMessages(['received_cost' => 'Total harga aktual wajib diisi untuk barang yang diterima.']);
                }

                $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($item->ingredient_id);

                $unitCostK = (int) round($cost * 1000 / $qty);
                $oldStock = (int) $ingredient->stock_qty;
                $base = max($oldStock, 0);
                $newStock = $oldStock + $qty;
                $newAvg = ($base + $qty) > 0
                    ? (int) round((($base * (int) $ingredient->avg_cost_k) + ($qty * $unitCostK)) / ($base + $qty))
                    : $unitCostK;

                $ingredient->update([
                    'stock_qty' => $newStock,
                    'avg_cost_k' => $newAvg,
                ]);

                IngredientMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'type' => 'purchase',
                    'qty_delta' => $qty,
                    'stock_after' => $newStock,
                    'unit_cost_k' => $unitCostK,
                    'reason' => 'Belanja #'.$locked->id,
                    'purchase_request_id' => $locked->id,
                    'user_id' => $user->id,
                ]);

                $item->update([
                    'received_qty' => $qty,
                    'received_cost' => $cost,
                ]);

                $receivedAny = true;
            }

            if (! $receivedAny) {
                throw ValidationException::withMessages(['received_qty' => 'Isi minimal satu jumlah barang yang diterima.']);
            }

            $locked->update([
                'status' => 'received',
                'received_by' => $user->id,
                'received_at' => now(),
            ]);

            return $locked->fresh(['items.ingredient']);
        });
    }
}
