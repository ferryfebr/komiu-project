<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\Setting;
use App\Models\Shift;
use App\Services\OrderEditService;
use App\Services\OrderService;
use App\Services\PrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly OrderEditService $edits,
        private readonly PrintService $print,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()->activeShift()) {
            $otherOpen = Shift::query()
                ->with('user')
                ->whereNull('closed_at')
                ->where('user_id', '!=', $request->user()->id)
                ->latest('opened_at')
                ->first();

            $message = $otherOpen
                ? 'Shift sedang dibuka oleh '.($otherOpen->user?->name ?? 'pengguna lain').' sejak '.$otherOpen->opened_at->format('d/m/Y H:i').' dan belum ditutup. '
                    .($request->user()->hasPermission('shift.view_all')
                        ? 'Anda dapat menutupnya dari halaman Shift.'
                        : 'Minta owner/SPV menutup shift tersebut terlebih dahulu.')
                : 'Buka shift dulu sebelum membuka halaman kasir.';

            return redirect()->route('shift.index')
                ->with('shift_locked', true)
                ->withErrors(['shift' => $message]);
        }

        $categories = Category::query()
            ->where('is_active', true)
            ->with([
                'menuItems' => fn ($q) => $q->with('discount')->orderBy('sort_order')->orderBy('name'),
                'menuItems.variants',
                'menuItems.modifierGroupLinks.group.options',
            ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $menu = $categories->map(fn ($category) => [
            'id' => $category->id,
            'name' => $category->name,
            'is_food' => str_contains(strtolower($category->name), 'makanan'),
            'items' => $category->menuItems->map(function ($item) {
                $discount = $item->discount;
                $discountLabel = $discount?->label();

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'image_url' => $item->imageUrl(),
                    'price' => $discount ? $discount->applyTo((int) $item->price) : (int) $item->price,
                    'original_price' => (int) $item->price,
                    'discount_label' => $discountLabel,
                    'is_dummy' => (bool) $item->is_dummy,
                    'available' => ! $item->isSoldOut(),
                    'sold_out_reason' => ! $item->is_available ? 'Habis' : ($item->track_stock && $item->stock_qty <= 0 ? 'Stok habis' : null),
                    'stock' => $item->track_stock ? $item->stock_qty : null,
                    'variants' => $item->variants->map(fn ($v) => [
                        'id' => $v->id,
                        'name' => $v->name,
                        'price' => $discount ? $discount->applyTo((int) $v->price) : (int) $v->price,
                        'original_price' => (int) $v->price,
                        'available' => $v->is_available,
                    ])->values(),
                    'modifier_groups' => $item->modifierGroupLinks
                        ->filter(fn ($link) => $link->group && $link->group->is_active)
                        ->sortBy('sort_order')
                        ->values()
                        ->map(fn ($link) => [
                            'id' => $link->group->id,
                            'name' => $link->group->name,
                            'selection' => $link->group->selection,
                            'is_required' => $link->group->is_required,
                            'max_select' => $link->group->max_select,
                            'sort_order' => $link->sort_order,
                            'variant_ids' => array_map('intval', $link->variant_ids ?? []),
                            'options' => $link->group->options
                                ->where('is_active', true)
                                ->values()
                                ->map(fn ($option) => [
                                    'id' => $option->id,
                                    'name' => $option->name,
                                    'short_label' => $option->short_label,
                                    'price_delta' => (int) $option->price_delta,
                                    'is_default' => (bool) $option->is_default,
                                    'sort_order' => (int) $option->sort_order,
                                ])->values(),
                        ])->values(),
                ];
            })->values(),
        ])->values();

        $shift = $request->user()->activeShift();

        $outlet = [
            'name' => Setting::get('outlet_name', 'Komiu Project'),
            'address' => Setting::get('outlet_address', ''),
            'footer' => Setting::get('receipt_footer', ''),
            'width' => max(32, (int) (Printer::cashier()?->chars_per_line ?: 48)),
            'kitchen_width' => max(32, (int) ((Printer::kitchen() ?? Printer::cashier())?->chars_per_line ?: 48)),
            'cashier' => $request->user()->name,
        ];

        $activeOrder = null;

        if ($request->filled('order')) {
            $order = Order::with(['items', 'shift'])->findOrFail($request->integer('order'));
            $this->authorizeOrder($request, $order);

            if (! $order->isOpen()) {
                return redirect()->route('orders.index')->withErrors(['order' => 'Order ini sudah tidak aktif.']);
            }

            if (! $order->shift || $order->shift->closed_at !== null) {
                return redirect()->route('orders.index')->withErrors(['order' => 'Transaksi hanya bisa diedit saat shift masih berjalan.']);
            }

            $activeOrder = $this->orderData($order);
        }

        $qrisImage = Setting::qrisImageUrl();
        $canDiscount = $request->user()->hasPermission('discount.apply');

        return view('pos.index', compact('categories', 'menu', 'shift', 'outlet', 'activeOrder', 'qrisImage', 'canDiscount'));
    }

    public function nextNumber(): JsonResponse
    {
        return response()->json([
            'order_no' => $this->orders->nextOrderNo(false),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'type' => ['required_without:order_id', 'in:dine-in,takeaway'],
            'table_label' => ['nullable', 'string', 'max:30'],
            'queue_no' => ['nullable', 'string', 'max:20'],
            'customer_name' => ['required_without:order_id', 'nullable', 'string', 'max:60'],
            'items' => ['required_without:order_id', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:menu_item_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.service_type' => ['nullable', 'in:dine-in,takeaway'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'items.*.option_ids' => ['nullable', 'array'],
            'items.*.option_ids.*' => ['integer', 'exists:modifier_options,id'],
            'discount_type' => ['nullable', 'in:percent,nominal'],
            'discount_value' => ['nullable', 'integer', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:120'],
            'pay' => ['sometimes', 'boolean'],
            'method' => ['nullable', 'in:cash,qris,transfer,debit'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
        ]);

        $isAddition = ! empty($data['order_id']);

        if (! $isAddition) {
            $defaultType = $data['type'] ?? 'dine-in';
            $effectiveTypes = collect($data['items'] ?? [])
                ->map(fn ($row) => $row['service_type'] ?? $defaultType);

            if (! $effectiveTypes->contains('dine-in') && $effectiveTypes->contains('takeaway') && blank($data['queue_no'] ?? null)) {
                throw ValidationException::withMessages(['queue_no' => 'Nomor antrian wajib diisi.']);
            }
        }

        $sinceJobId = null;

        if ($isAddition) {
            $order = Order::findOrFail($data['order_id']);
            $this->authorizeOrder($request, $order);

            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
            }

            $sinceJobId = $this->print->latestJobId($order);

            $order = $this->orders->addItems($order, $request->user(), $data['items'] ?? []);
        } else {
            $order = $this->orders->create($request->user(), $data);
        }

        $change = 0;
        if ($request->boolean('pay') && $order->isOpen()) {
            $payment = $this->orders->pay(
                $order,
                $request->user(),
                $data['method'] ?? 'cash',
                isset($data['cash_received']) ? (int) $data['cash_received'] : null,
            );
            $change = $payment->change_amount;
            $order->refresh();
        }

        $message = match (true) {
            $order->status === 'paid' => "Pesanan {$order->order_no} lunas. Struk dan tiket dikirim ke printer.",
            $isAddition => "Pesanan {$order->order_no} diperbarui. Tiket tambahan dikirim ke printer dapur.",
            default => "Pesanan {$order->order_no} disimpan sebagai open bill. Tiket dikirim ke printer dapur.",
        };

        return response()->json([
            'order_no' => $order->order_no,
            'status' => $order->status,
            'total' => $order->total,
            'change' => $change,
            'order' => $this->orderData($order),
            'printbridge' => $this->printBridgePayload($order, null, $sinceJobId),
            'message' => $message,
        ]);
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        $user = $request->user();
        if (! $user->hasPermission('orders.view_all') && (int) $order->cashier_id !== (int) $user->id) {
            abort(403, 'Anda hanya bisa mengakses order milik sendiri.');
        }
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);

        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Order ini tidak berstatus terbuka.']);
        }

        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.menu_item_id' => ['nullable', 'integer', 'exists:menu_items,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:menu_item_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:99'],
            'items.*.service_type' => ['nullable', 'in:dine-in,takeaway'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'items.*.option_ids' => ['nullable', 'array'],
            'items.*.option_ids.*' => ['integer', 'exists:modifier_options,id'],
            'discount_type' => ['nullable', 'in:percent,nominal'],
            'discount_value' => ['nullable', 'integer', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:120'],
            'pay' => ['sometimes', 'boolean'],
            'method' => ['nullable', 'in:cash,qris,transfer,debit'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
        ]);

        $sinceJobId = $this->print->latestJobId($order);

        $order = $this->edits->syncOpenOrder($order, $request->user(), $data['items'], $data);

        $change = 0;
        if ($request->boolean('pay') && $order->isOpen()) {
            $payment = $this->orders->pay(
                $order,
                $request->user(),
                $data['method'] ?? 'cash',
                isset($data['cash_received']) ? (int) $data['cash_received'] : null,
            );
            $change = $payment->change_amount;
            $order->refresh();
        }

        $message = match (true) {
            $order->status === 'paid' => "Pesanan {$order->order_no} lunas. Struk dan tiket dikirim ke printer.",
            default => "Pesanan {$order->order_no} diperbarui. Tiket tambahan dikirim ke printer dapur.",
        };

        return response()->json([
            'order_no' => $order->order_no,
            'status' => $order->status,
            'total' => $order->total,
            'change' => $change,
            'order' => $this->orderData($order),
            'printbridge' => $this->printBridgePayload($order, null, $sinceJobId),
            'message' => $message,
        ]);
    }

    /**
     * @return array{id:int, order_no:string, status:string, type:string, label:?string, table_label:?string, queue_no:?string, customer_name:?string, total:int, lines:array<int, array<string, mixed>>}
     */
    private function orderData(Order $order): array
    {
        $order->loadMissing('items.modifiers');

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'type' => $order->type,
            'label' => $order->table_label ?: $order->queue_no,
            'table_label' => $order->table_label,
            'queue_no' => $order->queue_no,
            'customer_name' => $order->customer_name,
            'subtotal' => (int) $order->subtotal,
            'discount_type' => $order->discount_type,
            'discount_value' => $order->discount_value !== null ? (int) $order->discount_value : null,
            'discount_amount' => (int) $order->discount_amount,
            'discount_reason' => $order->discount_reason,
            'total' => (int) $order->total,
            'lines' => $order->items->where('status', 'active')->values()->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'key' => 'existing-'.$item->id,
                'menu_item_id' => $item->menu_item_id,
                'variant_id' => $item->variant_id,
                'name' => $item->name_snapshot,
                'price' => (int) $item->unit_price,
                'qty' => (int) $item->qty,
                'service_type' => $item->service_type ?: $order->type,
                'note' => $item->note,
                'option_ids' => $item->modifiers->pluck('option_id')->filter()->map(fn ($id) => (int) $id)->values()->all(),
                'modifiers' => $item->modifiers->map(fn ($modifier) => [
                    'option_id' => $modifier->option_id !== null ? (int) $modifier->option_id : null,
                    'group_name' => $modifier->group_name,
                    'option_name' => $modifier->option_name,
                    'short_label' => $modifier->short_label,
                    'price_delta' => (int) $modifier->price_delta,
                ])->values()->all(),
                'existing' => true,
            ])->all(),
        ];
    }

    private function printBridgePayload(Order $order, ?array $onlyTypes = null, ?int $sinceJobId = null): ?array
    {
        return $this->print->bridgePayload($order, $onlyTypes, $sinceJobId);
    }
}
