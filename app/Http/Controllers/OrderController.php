<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OrderEditService;
use App\Services\OrderService;
use App\Services\PrintService;
use App\Support\ExcelExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly OrderEditService $edits,
        private readonly PrintService $print,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $base = Order::query()->when(! $user->hasPermission('orders.view_all'), fn ($q) => $q->where('cashier_id', $user->id));

        $open = (clone $base)->where('status', 'open')
            ->with(['items', 'printJobs', 'cashier'])
            ->orderByDesc('opened_at')
            ->get();

        $recent = (clone $base)->whereIn('status', ['paid', 'void'])
            ->with('cashier')
            ->latest('opened_at')
            ->limit(20)
            ->get();

        $failedJobs = (clone $base)->whereHas('printJobs', fn ($q) => $q->where('status', 'failed'))->count();

        $outlet = [
            'name' => Setting::get('outlet_name', 'Komiu Project'),
            'address' => Setting::get('outlet_address', ''),
            'footer' => Setting::get('receipt_footer', ''),
            'width' => max(32, (int) (Printer::cashier()?->chars_per_line ?: 48)),
        ];

        $qrisImage = Setting::qrisImageUrl();

        return view('orders.index', compact('open', 'recent', 'failedJobs', 'outlet', 'qrisImage'));
    }

    public function completed(Request $request): View
    {
        $filters = $this->completedFilters($request);
        $query = $this->completedQuery($filters, $request->user());

        $orders = (clone $query)
            ->with(['cashier', 'items', 'payments', 'refunds', 'shift'])
            ->latest('opened_at')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'count' => (clone $query)->count(),
            'total' => (int) (clone $query)->sum('total'),
            'refund' => (int) (clone $query)->sum('refund_total'),
        ];

        $methodSummary = Payment::query()
            ->whereIn('order_id', (clone $query)->select('orders.id'))
            ->selectRaw('method, SUM(amount) as total, COUNT(DISTINCT order_id) as trx_count')
            ->groupBy('method')
            ->orderBy('method')
            ->get();

        return view('orders.completed', compact('orders', 'filters', 'summary', 'methodSummary'));
    }

    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        try {
            $filters = $this->completedFilters($request);
            $orders = $this->completedQuery($filters, $request->user())
                ->with(['cashier', 'payments'])
                ->withSum('items', 'qty')
                ->latest('opened_at')
                ->get();

            $rows = $orders->map(fn (Order $order) => [
                $order->order_no,
                $order->opened_at?->format('Y-m-d'),
                $order->opened_at?->format('H:i'),
                $order->cashier?->name,
                $order->type,
                $order->table_label ?: $order->queue_no,
                $order->status,
                $order->payments->pluck('method')->unique()->map(fn ($method) => Payment::methodLabel($method))->join(' + '),
                (int) $order->items_sum_qty,
                $order->subtotal,
                $order->original_total ?? $order->total,
                $order->refund_total,
                $order->total,
            ])->all();

            return ExcelExport::download(
                'transaksi-'.$filters['from'].'-sd-'.$filters['to'].'.xlsx',
                'Transaksi',
                [
                    ['header' => 'No Order', 'width' => 20],
                    ['header' => 'Tanggal', 'width' => 12],
                    ['header' => 'Jam', 'width' => 8],
                    ['header' => 'Kasir', 'width' => 22],
                    ['header' => 'Tipe', 'width' => 12],
                    ['header' => 'Meja/Antrian', 'width' => 14],
                    ['header' => 'Status', 'width' => 10],
                    ['header' => 'Metode Bayar', 'width' => 16],
                    ['header' => 'Jumlah Item', 'width' => 12],
                    ['header' => 'Subtotal', 'width' => 16, 'format' => '#,##0'],
                    ['header' => 'Total Asli', 'width' => 16, 'format' => '#,##0'],
                    ['header' => 'Refund', 'width' => 14, 'format' => '#,##0'],
                    ['header' => 'Net', 'width' => 16, 'format' => '#,##0'],
                ],
                $rows,
            );
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors([
                'export' => 'Export gagal dibuat. Coba lagi atau persempit rentang tanggal.',
            ]);
        }
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'method' => ['required', 'in:cash,qris,transfer,debit'],
            'cash_received' => ['nullable', 'integer', 'min:0'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        $sinceJobId = $this->print->latestJobId($order);

        $payment = $this->orders->pay(
            $order,
            $request->user(),
            $data['method'],
            isset($data['cash_received']) ? (int) $data['cash_received'] : null,
            $data['reference'] ?? null,
        );

        $order->refresh();

        return back()
            ->with('success', "Pesanan {$order->order_no} lunas. Kembalian Rp".number_format($payment->change_amount, 0, ',', '.').'.')
            ->with('printbridge', $this->print->bridgePayload($order, null, $sinceJobId));
    }

    public function void(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:120'],
        ]);

        $this->orders->void($order, $request->user(), $data['reason']);

        return back()->with('success', "Pesanan {$order->order_no} dibatalkan. Tiket batal dikirim ke printer.");
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'min:3', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:99'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
        ]);

        $this->edits->refundPaidOrder($order, $request->user(), $data['items'], $data['reason'] ?? null);

        $order->refresh();

        return back()->with('success', "Refund {$order->order_no} dicatat sebagai kas keluar tunai. Total refund Rp".number_format($order->refund_total, 0, ',', '.').'.');
    }

    public function bill(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        if (! $order->isOpen()) {
            return back()->withErrors(['print' => 'Struk open bill hanya bisa dicetak untuk order terbuka.']);
        }

        $sinceJobId = $this->print->latestJobId($order);

        $job = $this->print->createReceiptJob($order, null, false, 'bill');

        if (! $job) {
            return back()->withErrors(['print' => 'Printer kasir belum dikonfigurasi.']);
        }

        ActivityLogger::log('order_bill_print', "Cetak struk open bill {$order->order_no}", $order);

        return back()
            ->with('success', "Struk kasir {$order->order_no} dikirim ke printer.")
            ->with('printbridge', $this->print->bridgePayload($order, null, $sinceJobId));
    }

    public function reprint(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);

        if ($order->status !== 'paid') {
            return back()->withErrors(['print' => 'Struk hanya bisa dicetak ulang untuk transaksi lunas.']);
        }

        $sinceJobId = $this->print->latestJobId($order);

        $job = $this->print->createReceiptJob($order, null, true);

        if (! $job) {
            return back()->withErrors(['print' => 'Printer kasir belum dikonfigurasi.']);
        }

        ActivityLogger::log('order_reprint', "Cetak ulang struk {$order->order_no}", $order);

        return back()
            ->with('success', "Struk SALINAN {$order->order_no} dikirim ke printer kasir.")
            ->with('printbridge', $this->print->bridgePayload($order, null, $sinceJobId));
    }

    /**
     * @return array{from:string, to:string, status:string, method:?string, search:?string}
     */
    private function completedFilters(Request $request): array
    {
        return [
            'from' => $this->parseDate($request->query('from')) ?? now()->startOfMonth()->format('Y-m-d'),
            'to' => $this->parseDate($request->query('to')) ?? now()->format('Y-m-d'),
            'status' => in_array($request->query('status'), ['paid', 'void', 'refund', 'all'], true) ? $request->query('status') : 'paid',
            'method' => in_array($request->query('method'), Payment::METHODS, true) ? $request->query('method') : null,
            'search' => $request->query('search'),
        ];
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function completedQuery(array $filters, ?User $user = null)
    {
        return Order::query()
            ->when($user && ! $user->hasPermission('orders.view_all'), fn ($q) => $q->where('cashier_id', $user->id))
            ->whereBetween('opened_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ])
            ->when($filters['status'] === 'refund', fn ($q) => $q->where('status', 'paid')->where('refund_total', '>', 0))
            ->when(in_array($filters['status'], ['paid', 'void'], true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['status'] === 'all', fn ($q) => $q->whereIn('status', ['paid', 'void']))
            ->when($filters['method'], fn ($q) => $q->whereHas('payments', fn ($p) => $p->where('method', $filters['method'])))
            ->when($filters['search'], fn ($q) => $q->where('order_no', 'like', '%'.$filters['search'].'%'));
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        $user = $request->user();
        if (! $user->hasPermission('orders.view_all') && (int) $order->cashier_id !== (int) $user->id) {
            abort(403, 'Anda hanya bisa mengakses order milik sendiri.');
        }
    }
}
