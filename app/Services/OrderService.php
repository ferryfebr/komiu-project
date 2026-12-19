<?php

namespace App\Services;

use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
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
     * @param  array{type?:string, table_label?:?string, queue_no?:?string, idempotency_key:string, items:array<int,array{menu_item_id:int, variant_id?:?int, qty:int, note?:?string}>}  $payload
     */
    public function create(User $user, array $payload): Order
    {
        $existing = Order::where('idempotency_key', $payload['idempotency_key'])->first();
        if ($existing) {
            if ((int) $existing->cashier_id !== (int) $user->id) {
                throw ValidationException::withMessages(['order' => 'Kunci idempotensi sudah dipakai.']);
            }

            return $existing;
        }

        $shift = $user->activeShift();
        if (! $shift) {
            throw ValidationException::withMessages(['shift' => 'Buka shift dulu sebelum membuat pesanan.']);
        }

        $order = DB::transaction(function () use ($user, $payload, $shift) {
            $order = Order::create([
                'order_no' => $this->nextOrderNo(),
                'table_label' => $payload['table_label'] ?? null,
                'queue_no' => $payload['queue_no'] ?? null,
                'customer_name' => isset($payload['customer_name']) ? trim(substr((string) $payload['customer_name'], 0, 60)) ?: null : null,
                'type' => $payload['type'] ?? 'dine-in',
                'status' => 'open',
                'subtotal' => 0,
                'total' => 0,
                'cashier_id' => $user->id,
                'shift_id' => $shift->id,
                'idempotency_key' => $payload['idempotency_key'],
                'opened_at' => now(),
            ]);

            $subtotal = $this->appendItems($order, $user, $payload['items'], 1, $payload['type'] ?? 'dine-in');

            if ($subtotal <= 0) {
                throw ValidationException::withMessages(['items' => 'Pesanan kosong.']);
            }

            $settings = $this->discount->extract($payload, null, $user);
            $order->update($this->discount->orderAttributes($settings, $subtotal));
            $order->load(['items.menuItem.category', 'cashier']);

            // Pesanan baru selalu mencetak tiket dapur batch 1.
            // Open bill tidak mencetak struk kasir otomatis; struk hanya bila diminta manual.
            $this->print->createKitchenJobs($order, 1, 'kitchen');

            return $order->fresh(['items', 'payments', 'cashier', 'printJobs']);
        });

        ActivityLogger::log('order_created', "Pesanan {$order->order_no} dibuat", $order, ['total' => $order->total], $user);

        if ($order->id % 200 === 0) {
            $guard = app(StorageGuard::class);
            $guard->trimOrders();
            $guard->trimActivityLogs();
        }

        return $order;
    }

    /**
     * @param  array<int, array{menu_item_id:int, variant_id?:?int, qty:int, note?:?string}>  $rows
     */
    public function addItems(Order $order, User $user, array $rows): Order
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu item tambahan.']);
        }

        $order = DB::transaction(function () use ($order, $user, $rows) {
            $locked = Order::with('items')->lockForUpdate()->findOrFail($order->id);
            $batchNo = (int) $locked->items->max('batch_no') + 1;

            $this->appendItems($locked, $user, $rows, $batchNo);

            $subtotal = $locked->activeItems()->get()->sum(fn (OrderItem $item) => $item->lineTotal());
            $settings = $this->discount->extract([], $locked, $user);
            $locked->update($this->discount->orderAttributes($settings, $subtotal));
            $locked->load(['items.menuItem.category', 'cashier']);

            $this->print->createKitchenJobs($locked, $batchNo, 'kitchen_add');

            return $locked->fresh(['items', 'payments', 'cashier', 'printJobs']);
        });

        ActivityLogger::log('order_items_added', "Item tambahan untuk {$order->order_no}", $order, ['total' => $order->total], $user);

        return $order;
    }

    /**
     * @param  array<int, array{menu_item_id:int, variant_id?:?int, qty:int, note?:?string, option_ids?:array<int, int>}>  $rows
     */
    private function appendItems(Order $order, User $user, array $rows, int $batchNo, ?string $defaultServiceType = null): int
    {
        $subtotal = 0;
        $defaultServiceType = $order->type ?: 'dine-in';

        foreach ($rows as $row) {
            $menu = MenuItem::with(['variants', 'discount'])->lockForUpdate()->find($row['menu_item_id'] ?? null);
            if (! $menu || ! $menu->is_available || ($menu->track_stock && $menu->stock_qty <= 0)) {
                throw ValidationException::withMessages(['items' => 'Ada item yang tidak tersedia.']);
            }

            $qty = max(1, min(99, (int) ($row['qty'] ?? 1)));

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
            $unitPrice = (int) $unitPrice + $selection['price_delta'];

            if ($hasRecipe) {
                $unitHpp = $this->hpp->fromConsumption($consumption, $this->hpp->manualCost($menu, $variant?->id));
            }

            if ($menu->track_stock) {
                if ($menu->stock_qty < $qty) {
                    throw ValidationException::withMessages(['items' => "Stok {$menu->name} tidak cukup."]);
                }

                $menu->decrement('stock_qty', $qty);
                StockMovement::create([
                    'menu_item_id' => $menu->id,
                    'type' => 'sale',
                    'qty_delta' => -$qty,
                    'stock_after' => $menu->stock_qty,
                    'reason' => 'Penjualan',
                    'order_id' => $order->id,
                    'user_id' => $user->id,
                ]);
            }

            $item = OrderItem::create([
                'order_id' => $order->id,
                'menu_item_id' => $menu->id,
                'variant_id' => $variant?->id,
                'name_snapshot' => $name,
                'unit_price' => $unitPrice,
                'unit_hpp' => $unitHpp,
                'qty' => $qty,
                'service_type' => in_array($row['service_type'] ?? null, ['dine-in', 'takeaway'], true)
                    ? $row['service_type']
                    : $defaultServiceType,
                'note' => isset($row['note']) ? trim(substr($row['note'], 0, 120)) : null,
                'consumption' => $consumption === [] ? null : $consumption,
                'batch_no' => $batchNo,
                'status' => 'active',
            ]);

            foreach ($selection['options'] as $option) {
                OrderItemModifier::create([
                    'order_item_id' => $item->id,
                    'option_id' => $option->id,
                    'group_name' => $option->group?->name ?? '-',
                    'option_name' => $option->name,
                    'short_label' => $option->short_label,
                    'price_delta' => $option->price_delta,
                ]);
            }

            $this->consumption->consume($order, $item, $user);

            $subtotal += $unitPrice * $qty;
        }

        return $subtotal;
    }

    public function pay(Order $order, User $user, string $method, ?int $cashReceived = null, ?string $reference = null): Payment
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
        }

        $method = in_array($method, Payment::METHODS, true) ? $method : 'cash';
        $total = (int) $order->total;
        $change = 0;
        $amount = $total;

        if ($method === 'cash') {
            $cashReceived = (int) $cashReceived;
            if ($cashReceived < $total) {
                throw ValidationException::withMessages(['cash_received' => 'Uang tunai kurang dari total.']);
            }
            $change = $cashReceived - $total;
        } else {
            $cashReceived = null;
        }

        $payment = DB::transaction(function () use ($order, $user, $method, $amount, $cashReceived, $change, $reference) {
            $payment = Payment::create([
                'order_id' => $order->id,
                'method' => $method,
                'amount' => $amount,
                'cash_received' => $cashReceived,
                'change_amount' => $change,
                'reference' => $reference,
                'received_by' => $user->id,
                'paid_at' => now(),
            ]);

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $order->load(['items', 'payments', 'cashier']);

            if ($method === 'cash') {
                $this->cash->recordIn((int) $order->total, 'Penjualan tunai', 'Pembayaran '.$order->order_no, $user, 'order', $order->id);
            }

            $this->print->createReceiptJob($order);
            DailySummary::addPaidOrder($order);

            return $payment;
        });

        ActivityLogger::log('order_paid', "Pesanan {$order->order_no} lunas ({$method})", $order, ['total' => $order->total, 'change' => $change], $user);

        return $payment;
    }

    public function void(Order $order, User $user, string $reason, ?User $approver = null): Order
    {
        if ($order->status === 'void') {
            throw ValidationException::withMessages(['order' => 'Order sudah dibatalkan.']);
        }

        if ($order->status === 'paid' && ! $user->hasPermission('orders.void_paid.approve')) {
            throw ValidationException::withMessages(['order' => 'Pembatalan setelah bayar butuh persetujuan owner.']);
        }

        $wasPaid = $order->status === 'paid';

        $order = DB::transaction(function () use ($order, $user, $reason, $approver, $wasPaid) {
            $order->load('items');

            if ($wasPaid) {
                DailySummary::removePaidOrder($order);
            }

            $this->print->createVoidJobs($order);

            foreach ($order->items as $item) {
                if ($item->status !== 'active') {
                    continue;
                }

                $this->consumption->return($item, (int) $item->qty, $user, $reason);

                $item->update([
                    'status' => 'void',
                    'void_reason' => $reason,
                    'voided_by' => $user->id,
                ]);

                $menu = $item->menuItem;
                if ($menu?->track_stock) {
                    $menu->increment('stock_qty', $item->qty);
                    StockMovement::create([
                        'menu_item_id' => $menu->id,
                        'type' => 'void_return',
                        'qty_delta' => $item->qty,
                        'stock_after' => $menu->stock_qty,
                        'reason' => $reason,
                        'order_id' => $order->id,
                        'user_id' => $user->id,
                    ]);
                }
            }

            $order->update([
                'status' => 'void',
                'voided_at' => now(),
                'void_reason' => $reason,
                'voided_by' => $user->id,
                'void_approved_by' => $user->hasPermission('orders.void_paid.approve') ? $user->id : $approver?->id,
            ]);

            return $order->fresh(['items', 'payments']);
        });

        ActivityLogger::log('order_void', "Pesanan {$order->order_no} dibatalkan", $order, ['reason' => $reason], $user);

        return $order;
    }

    public function nextOrderNo(bool $consume = true): string
    {
        $date = now()->format('Ymd');
        $prefix = 'A-'.$date.'-';
        $key = 'order_sequence_'.$date;

        $last = Order::where('order_no', 'like', $prefix.'%')
            ->orderByDesc('order_no')
            ->lockForUpdate()
            ->first();

        $fromOrders = $last ? (int) substr($last->order_no, strlen($prefix)) : 0;
        $seq = max($fromOrders, (int) Setting::get($key, '0')) + 1;

        if ($consume) {
            Setting::put($key, (string) $seq);
        }

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
