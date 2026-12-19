<?php

namespace App\Services;

use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\OrderRefund;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderEditService
{
    public function __construct(
        private readonly PrintService $print,
        private readonly ModifierResolver $modifiers,
        private readonly RecipeConsumptionService $consumption,
        private readonly HppCalculator $hpp,
        private readonly DiscountService $discount,
        private readonly CashService $cash,
    ) {}

    /**
     * Sinkronkan isi open bill dengan daftar item yang diinginkan kasir.
     *
     * @param  array<int, array{id?:?int, menu_item_id?:?int, variant_id?:?int, qty?:int, note?:?string, option_ids?:array<int, int>}>  $lines
     */
    public function syncOpenOrder(Order $order, User $user, array $lines, array $discountPayload = []): Order
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
        }

        $this->assertShiftRunning($order);

        $order = DB::transaction(function () use ($order, $user, $lines, $discountPayload) {
            $locked = Order::with(['items.modifiers'])->lockForUpdate()->findOrFail($order->id);
            $existing = $locked->items->keyBy('id');
            $submittedIds = [];
            $printItems = [];
            $newBatch = (int) $locked->items->max('batch_no') + 1;
            $hasPrint = false;

            foreach ($lines as $row) {
                $id = isset($row['id']) ? (int) $row['id'] : null;
                $qty = max(0, min(99, (int) ($row['qty'] ?? 0)));
                $note = $this->cleanNote($row['note'] ?? null);

                if ($id) {
                    /** @var OrderItem|null $item */
                    $item = $existing->get($id);
                    if (! $item || $item->status !== 'active') {
                        throw ValidationException::withMessages(['items' => 'Ada item lama yang tidak ditemukan pada order ini.']);
                    }

                    $submittedIds[] = $id;

                    if ($qty === 0) {
                        $this->voidItem($item, $user, 'Dihapus saat edit');

                        continue;
                    }

                    $noteChanged = trim((string) $item->note) !== trim((string) $note);
                    $oldQty = (int) $item->qty;
                    $optionIdsProvided = array_key_exists('option_ids', $row);
                    $variantProvided = array_key_exists('variant_id', $row);

                    $oldService = $item->service_type ?: $locked->type;
                    $newService = array_key_exists('service_type', $row) && in_array($row['service_type'], ['dine-in', 'takeaway'], true)
                        ? $row['service_type']
                        : $oldService;
                    $serviceChanged = $newService !== $oldService;

                    if ($serviceChanged) {
                        $item->update(['service_type' => $newService]);
                        $serviceItem = $item->replicate(['id']);
                        $serviceItem->service_type = $newService;
                        $serviceItem->kitchen_label = 'PERUBAHAN';
                        $serviceItem->setRelation('modifiers', $item->modifiers);
                        $printItems[] = $serviceItem;
                        $hasPrint = true;
                    }

                    if ($optionIdsProvided || $variantProvided) {
                        $oldOptionIds = $item->modifiers
                            ->pluck('option_id')
                            ->filter()
                            ->map(fn ($optionId) => (int) $optionId)
                            ->sort()
                            ->values()
                            ->all();
                        $newOptionIds = collect($row['option_ids'] ?? [])
                            ->map(fn ($optionId) => (int) $optionId)
                            ->filter()
                            ->sort()
                            ->values()
                            ->all();
                        $oldVariantId = $item->variant_id !== null ? (int) $item->variant_id : null;
                        $newVariantId = array_key_exists('variant_id', $row)
                            ? ($row['variant_id'] !== null ? (int) $row['variant_id'] : null)
                            : $oldVariantId;

                        if ($newOptionIds !== $oldOptionIds || $newVariantId !== $oldVariantId) {
                            $this->returnConfiguredStock($item, $oldQty, $user, 'Perubahan pilihan saat edit');

                            $configRow = $row;
                            $configRow['variant_id'] = $newVariantId;
                            $config = $this->resolveConfig($configRow, $item->menu_item_id);
                            $item->update([
                                'variant_id' => $config['variant']?->id,
                                'name_snapshot' => $config['name'],
                                'unit_price' => $config['unit_price'],
                                'unit_hpp' => $config['unit_hpp'],
                                'qty' => $qty,
                                'service_type' => $newService,
                                'note' => $note,
                                'consumption' => $config['consumption'] === [] ? null : $config['consumption'],
                            ]);
                            $this->replaceModifiers($item, $config['selection']['options']);
                            $this->consumeConfiguredStock($locked, $item, $config, $qty, $user, 'Perubahan pilihan saat edit');
                            $item->refresh();
                            $item->load('modifiers');

                            $printItem = $item->replicate(['id']);
                            $printItem->setRelation('modifiers', $item->modifiers);
                            $printItem->kitchen_label = 'PERUBAHAN';
                            $printItems[] = $printItem;
                            $hasPrint = true;

                            $submittedIds[] = $id;

                            continue;
                        }
                    }

                    if ($qty < $oldQty) {
                        $this->reduceItem($item, $oldQty - $qty, $user, 'Dikurangi saat edit');
                        $item->update(['note' => $note]);

                        if ($noteChanged) {
                            $this->queueNoteChangePrint($item, $qty, $note, $printItems);
                            $hasPrint = true;
                        }
                    } elseif ($qty > $oldQty) {
                        $delta = $qty - $oldQty;
                        $this->consumeStock($item->menuItem, $delta, $locked, $user, 'Penambahan saat edit');
                        $this->consumption->consume($locked, $item, $user, $delta);

                        $deltaItem = $item->replicate(['id']);
                        $deltaItem->qty = $delta;
                        $deltaItem->note = $note;
                        $deltaItem->setRelation('modifiers', $item->modifiers);
                        $deltaItem->kitchen_label = 'PENAMBAHAN';
                        $printItems[] = $deltaItem;
                        $hasPrint = true;

                        $item->update(['qty' => $qty, 'note' => $note]);
                    } else {
                        $item->update(['note' => $note]);

                        if ($noteChanged) {
                            $this->queueNoteChangePrint($item, $qty, $note, $printItems);
                            $hasPrint = true;
                        }
                    }

                    continue;
                }

                if ($qty < 1) {
                    continue;
                }

                $item = $this->createItem($locked, $user, $row, $qty, $note, $newBatch);
                $submittedIds[] = $item->id;
                $item->kitchen_label = 'PENAMBAHAN';
                $printItems[] = $item;
                $hasPrint = true;
            }

            foreach ($locked->items as $item) {
                if ($item->status === 'active' && ! in_array($item->id, $submittedIds, true)) {
                    $this->voidItem($item, $user, 'Dihapus saat edit');
                }
            }

            $active = $locked->activeItems()->with('menuItem.category')->get();
            if ($active->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Order harus menyisakan minimal satu pesanan.']);
            }

            $subtotal = (int) $active->sum(fn (OrderItem $item) => $item->lineTotal());
            $settings = $this->discount->extract($discountPayload, $locked, $user);
            $locked->update($this->discount->orderAttributes($settings, $subtotal));
            $locked->load(['items', 'cashier']);

            if ($hasPrint && $printItems !== []) {
                $this->print->createKitchenJobForItems($locked, $printItems, 'kitchen_add', $newBatch);
            }

            return $locked->fresh(['items', 'payments', 'cashier', 'printJobs']);
        });

        ActivityLogger::log('order_edited', "Pesanan {$order->order_no} diedit", $order, ['total' => $order->total], $user);

        return $order;
    }

    /**
     * Refund/kurangi item pada transaksi yang sudah lunas. Tambah item tidak diizinkan.
     *
     * @param  array<int, array{id:int, qty:int, note?:?string}>  $adjustments
     */
    public function refundPaidOrder(Order $order, User $user, array $adjustments, ?string $reason = null): Order
    {
        if ($order->status !== 'paid') {
            throw ValidationException::withMessages(['order' => 'Refund hanya untuk transaksi yang sudah lunas.']);
        }

        $this->assertShiftRunning($order);

        $reason = trim((string) $reason) ?: 'Koreksi transaksi';

        $order = DB::transaction(function () use ($order, $user, $adjustments, $reason) {
            $locked = Order::with(['items.menuItem.category'])->lockForUpdate()->findOrFail($order->id);
            $items = $locked->items->keyBy('id');
            $refundTotal = 0;
            $refundHpp = 0;
            $removedQty = [];
            $removedRevenue = [];
            $removedNames = [];
            $changed = false;

            foreach ($adjustments as $row) {
                $id = (int) ($row['id'] ?? 0);
                /** @var OrderItem|null $item */
                $item = $items->get($id);
                if (! $item || $item->status !== 'active') {
                    continue;
                }

                $newQty = max(0, min((int) $item->qty, (int) ($row['qty'] ?? $item->qty)));
                $note = array_key_exists('note', $row) ? $this->cleanNote($row['note']) : $item->note;

                if ($newQty < $item->qty) {
                    $removed = (int) $item->qty - $newQty;
                    $amount = (int) $item->unit_price * $removed;

                    if ($newQty === 0) {
                        $this->voidItem($item, $user, $reason);
                    } else {
                        $this->reduceItem($item, $removed, $user, $reason);
                    }

                    $category = $item->menuItem?->category;
                    if ($category) {
                        $removedQty[$category->id] = ($removedQty[$category->id] ?? 0) + $removed;
                        $removedRevenue[$category->id] = ($removedRevenue[$category->id] ?? 0) + $amount;
                        $removedNames[$category->id] = $category->name;
                    }

                    $itemHpp = (int) ($item->unit_hpp ?? 0);
                    $hppAmount = $itemHpp * $removed;

                    OrderRefund::create([
                        'order_id' => $locked->id,
                        'order_item_id' => $item->id,
                        'amount' => $amount,
                        'method' => 'cash',
                        'hpp' => $hppAmount,
                        'qty' => $removed,
                        'reason' => $reason,
                        'created_by' => $user->id,
                    ]);

                    $refundTotal += $amount;
                    $refundHpp += $hppAmount;
                    $changed = true;
                }

                if ($note !== $item->note) {
                    $item->update(['note' => $note]);
                    $changed = true;
                }
            }

            if (! $changed) {
                throw ValidationException::withMessages(['items' => 'Tidak ada perubahan pada transaksi ini.']);
            }

            $active = $locked->activeItems()->get();
            $net = (int) $active->sum(fn (OrderItem $item) => $item->lineTotal());

            $locked->update([
                'original_total' => $locked->original_total ?? (int) $locked->total,
                'refund_total' => (int) $locked->refund_total + $refundTotal,
                'subtotal' => $net,
                'total' => $net,
            ]);

            if ($refundTotal > 0) {
                $delta = [];
                foreach ($removedQty as $categoryId => $qty) {
                    $delta[] = [
                        'id' => (int) $categoryId,
                        'name' => (string) ($removedNames[$categoryId] ?? ('#'.$categoryId)),
                        'qty' => (int) $qty,
                        'revenue' => (int) ($removedRevenue[$categoryId] ?? 0),
                    ];
                }

                DailySummary::applyRefund($locked, $refundTotal, $delta, $refundHpp);

                $this->cash->recordOut(
                    $refundTotal,
                    'Refund',
                    'Refund '.$locked->order_no.': '.$reason,
                    $user,
                    'order',
                    $locked->id,
                );
            }

            return $locked->fresh(['items', 'payments', 'cashier', 'refunds']);
        });

        ActivityLogger::log('order_refunded', "Refund {$order->order_no}", $order, [
            'refund' => $order->refund_total,
            'reason' => $reason,
        ], $user);

        return $order;
    }

    /**
     * Item yang hanya berubah keterangan/rasa tetap perlu dicetak ulang ke dapur
     * (tiket koreksi) agar dapur tahu perubahan terbaru.
     *
     * @param  array<int, OrderItem>  $printItems
     */
    private function queueNoteChangePrint(OrderItem $item, int $qty, ?string $note, array &$printItems): void
    {
        $clone = $item->replicate(['id']);
        $clone->qty = $qty;
        $clone->note = $note;
        $clone->setRelation('modifiers', $item->modifiers);
        $clone->kitchen_label = 'PERUBAHAN';
        $printItems[] = $clone;
    }

    private function createItem(Order $order, User $user, array $row, int $qty, ?string $note, int $batchNo): OrderItem
    {
        $config = $this->resolveConfig($row, $row['menu_item_id'] ?? null);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'menu_item_id' => $config['menu']->id,
            'variant_id' => $config['variant']?->id,
            'name_snapshot' => $config['name'],
            'unit_price' => $config['unit_price'],
            'unit_hpp' => $config['unit_hpp'],
            'qty' => $qty,
            'service_type' => in_array($row['service_type'] ?? null, ['dine-in', 'takeaway'], true)
                ? $row['service_type']
                : ($order->type ?: 'dine-in'),
            'note' => $note,
            'consumption' => $config['consumption'] === [] ? null : $config['consumption'],
            'batch_no' => $batchNo,
            'status' => 'active',
        ]);

        $this->replaceModifiers($item, $config['selection']['options']);
        $this->consumeConfiguredStock($order, $item, $config, $qty, $user, 'Penambahan saat edit');
        $item->load('modifiers');

        return $item;
    }

    /**
     * @return array{menu: MenuItem, variant: ?MenuItemVariant, name: string, unit_price: int, unit_hpp: ?int, consumption: array<int, array{ingredient_id:int, qty_per_unit:int}>, selection: array<string, mixed>}
     */
    private function resolveConfig(array $row, int|string|null $menuItemId): array
    {
        $menu = MenuItem::with(['variants', 'discount'])->lockForUpdate()->find($menuItemId);
        if (! $menu || ! $menu->is_available || ($menu->track_stock && $menu->stock_qty <= 0)) {
            throw ValidationException::withMessages(['items' => 'Ada item yang tidak tersedia.']);
        }

        $unitPrice = $menu->discount ? $menu->discount->applyTo((int) $menu->price) : (int) $menu->price;
        $unitHpp = $menu->hpp;
        $name = $menu->name;
        $variant = null;

        if (! empty($row['variant_id'])) {
            $variant = $menu->variants->firstWhere('id', (int) $row['variant_id']);
            if (! $variant || ! $variant->is_available) {
                throw ValidationException::withMessages(['items' => 'Varian item tidak tersedia.']);
            }
            $unitPrice = $menu->discount ? $menu->discount->applyTo((int) $variant->price) : (int) $variant->price;
            $unitHpp = $variant->hpp ?? $menu->hpp;
            $name .= ' - '.$variant->name;
        }

        $hasRecipe = $menu->recipes()->exists();

        if ($menu->track_stock && $hasRecipe) {
            throw ValidationException::withMessages([
                'items' => 'Menu tidak boleh memakai stok menu dan resep bahan sekaligus.',
            ]);
        }

        $selection = $this->modifiers->resolve($menu, $variant?->id, $row['option_ids'] ?? []);
        $consumption = $this->consumption->resolve($menu, $variant?->id, $selection['options']);

        if ($hasRecipe) {
            $unitHpp = $this->hpp->fromConsumption($consumption, $this->hpp->manualCost($menu, $variant?->id));
        }

        return [
            'menu' => $menu,
            'variant' => $variant,
            'name' => $name,
            'unit_price' => $unitPrice + $selection['price_delta'],
            'unit_hpp' => $unitHpp,
            'consumption' => $consumption,
            'selection' => $selection,
        ];
    }

    private function replaceModifiers(OrderItem $item, Collection $options): void
    {
        $item->modifiers()->delete();

        foreach ($options as $option) {
            OrderItemModifier::create([
                'order_item_id' => $item->id,
                'option_id' => $option->id,
                'group_name' => $option->group?->name ?? '-',
                'option_name' => $option->name,
                'short_label' => $option->short_label,
                'price_delta' => $option->price_delta,
            ]);
        }
    }

    private function consumeConfiguredStock(Order $order, OrderItem $item, array $config, int $qty, User $user, string $reason): void
    {
        $this->consumeStock($config['menu'], $qty, $order, $user, $reason);
        $this->consumption->consume($order, $item, $user, $qty);
    }

    private function returnConfiguredStock(OrderItem $item, int $qty, User $user, string $reason): void
    {
        $this->returnStock($item->menuItem, $qty, $item->order_id, $user, $reason);
        $this->consumption->return($item, $qty, $user, $reason);
    }

    private function voidItem(OrderItem $item, User $user, string $reason): void
    {
        $this->returnConfiguredStock($item, (int) $item->qty, $user, $reason);

        $item->update([
            'status' => 'void',
            'void_reason' => $reason,
            'voided_by' => $user->id,
        ]);
    }

    private function reduceItem(OrderItem $item, int $qty, User $user, string $reason): void
    {
        if ($qty <= 0) {
            return;
        }

        $item->update(['qty' => max(0, (int) $item->qty - $qty)]);
        $this->returnConfiguredStock($item, $qty, $user, $reason);
    }

    private function consumeStock(?MenuItem $menu, int $qty, Order $order, User $user, string $reason): void
    {
        if (! $menu || ! $menu->track_stock) {
            return;
        }

        if ((int) $menu->stock_qty < $qty) {
            throw ValidationException::withMessages(['items' => "Stok {$menu->name} tidak cukup."]);
        }

        $menu->decrement('stock_qty', $qty);
        $menu->refresh();

        StockMovement::create([
            'menu_item_id' => $menu->id,
            'type' => 'sale',
            'qty_delta' => -$qty,
            'stock_after' => $menu->stock_qty,
            'reason' => $reason,
            'order_id' => $order->id,
            'user_id' => $user->id,
        ]);
    }

    private function returnStock(?MenuItem $menu, int $qty, int $orderId, User $user, string $reason): void
    {
        if (! $menu || ! $menu->track_stock || $qty <= 0) {
            return;
        }

        $menu->increment('stock_qty', $qty);
        $menu->refresh();

        StockMovement::create([
            'menu_item_id' => $menu->id,
            'type' => 'void_return',
            'qty_delta' => $qty,
            'stock_after' => $menu->stock_qty,
            'reason' => $reason,
            'order_id' => $orderId,
            'user_id' => $user->id,
        ]);
    }

    private function assertShiftRunning(Order $order): void
    {
        $order->loadMissing('shift');
        if (! $order->shift || $order->shift->closed_at !== null) {
            throw ValidationException::withMessages([
                'shift' => 'Transaksi hanya bisa diedit atau direfund saat shift masih berjalan.',
            ]);
        }
    }

    private function cleanNote(mixed $note): ?string
    {
        $note = trim(substr((string) $note, 0, 120));

        return $note === '' ? null : $note;
    }
}
