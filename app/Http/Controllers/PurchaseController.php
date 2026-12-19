<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\PurchaseRequest;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        if (! in_array($status, ['pending', 'approved', 'rejected', 'received'], true)) {
            $status = null;
        }

        $requests = PurchaseRequest::query()
            ->with(['items.ingredient', 'requester', 'approver', 'rejector', 'receiver'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->limit(60)
            ->get();

        $pendingCount = PurchaseRequest::where('status', 'pending')->count();

        return view('purchases.index', compact('requests', 'status', 'pendingCount'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $forcedStation = $user->isKitchen() ? 'kitchen' : ($user->isBar() ? 'bar' : null);

        $data = $request->validate([
            'station' => [$forcedStation ? 'nullable' : 'required', Rule::in(['kitchen', 'bar'])],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000000'],
            'items.*.estimated_cost' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ]);

        $station = $forcedStation ?? $data['station'];

        foreach ($data['items'] as $row) {
            $ingredient = Ingredient::find($row['ingredient_id']);
            if (! $ingredient || ! in_array($ingredient->station, [$station, 'shared'], true)) {
                throw ValidationException::withMessages(['items' => 'Ada bahan yang bukan milik station '.ucfirst($station).'.']);
            }
        }

        $purchase = DB::transaction(function () use ($data, $station, $user) {
            $purchase = PurchaseRequest::create([
                'station' => $station,
                'requested_by' => $user->id,
                'status' => 'pending',
                'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
            ]);

            foreach ($data['items'] as $row) {
                $purchase->items()->create([
                    'ingredient_id' => $row['ingredient_id'],
                    'qty' => (int) $row['qty'],
                    'estimated_cost' => isset($row['estimated_cost']) ? (int) $row['estimated_cost'] : null,
                ]);
            }

            return $purchase;
        });

        ActivityLogger::log('purchase_requested', 'Pengajuan belanja #'.$purchase->id.' ('.$purchase->stationLabel().')', $purchase);

        return back()->with('success', 'Pengajuan belanja dikirim. Menunggu persetujuan owner.');
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        if ($purchaseRequest->status !== 'pending') {
            return back()->withErrors(['purchase' => 'Pengajuan ini sudah diproses.']);
        }

        $purchaseRequest->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        ActivityLogger::log('purchase_approved', 'Belanja #'.$purchaseRequest->id.' disetujui', $purchaseRequest);

        return back()->with('success', 'Pengajuan belanja disetujui. Kitchen/bar bisa melakukan pembelian lalu mencatat penerimaan barang.');
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate([
            'rejected_reason' => ['required', 'string', 'min:3', 'max:160'],
        ]);

        if ($purchaseRequest->status !== 'pending') {
            return back()->withErrors(['purchase' => 'Pengajuan ini sudah diproses.']);
        }

        $purchaseRequest->update([
            'status' => 'rejected',
            'rejected_by' => $request->user()->id,
            'rejected_reason' => $data['rejected_reason'],
            'rejected_at' => now(),
        ]);

        ActivityLogger::log('purchase_rejected', 'Belanja #'.$purchaseRequest->id.' ditolak', $purchaseRequest, [
            'reason' => $data['rejected_reason'],
        ]);

        return back()->with('success', 'Pengajuan belanja ditolak.');
    }

    public function receive(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $user = $request->user();
        $station = $user->isKitchen() ? 'kitchen' : ($user->isBar() ? 'bar' : null);

        if ($station && $purchaseRequest->station !== $station) {
            abort(403, 'Pengajuan ini milik station lain.');
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.received_qty' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'items.*.received_cost' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ]);

        $this->inventory->receivePurchase($purchaseRequest, $user, $data['items']);

        ActivityLogger::log('purchase_received', 'Barang belanja #'.$purchaseRequest->id.' diterima', $purchaseRequest);

        return back()->with('success', 'Barang diterima. Stok dan harga rata-rata bahan diperbarui tanpa mengurangi kas.');
    }
}
