<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\ExcelExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $user->activeShift();
        $canViewAllShifts = $user->hasPermission('shift.view_all');

        $openShifts = Shift::query()
            ->with('user')
            ->whereNull('closed_at')
            ->latest('opened_at')
            ->get();
        $otherOpenShifts = $openShifts->filter(fn (Shift $shift) => (int) $shift->user_id !== (int) $user->id)->values();
        $blockingShift = ! $active ? $otherOpenShifts->first() : null;

        $historyQuery = Shift::query()->with('user');

        if ($canViewAllShifts) {
            $cashiers = User::query()
                ->whereIn('role', [Role::Owner->value, Role::Spv->value, Role::Kasir->value])
                ->orderBy('name')
                ->get();
            $historyQuery->when(
                $request->integer('user_id'),
                fn ($q, $userId) => $q->where('user_id', $userId)
            );
        } else {
            $cashiers = collect();
            $historyQuery->where('user_id', $user->id);
        }

        $history = $historyQuery->latest('opened_at')->paginate(15)->withQueryString();

        $cashIn = 0;
        if ($active) {
            $cashIn = (int) Payment::query()
                ->join('orders', 'orders.id', '=', 'payments.order_id')
                ->where('orders.shift_id', $active->id)
                ->where('orders.status', 'paid')
                ->where('payments.method', 'cash')
                ->sum('payments.amount');
        }

        return view('shift.index', compact(
            'active', 'history', 'cashIn', 'cashiers', 'canViewAllShifts', 'otherOpenShifts', 'blockingShift'
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();

        $query = Shift::with('user');

        if ($user->hasPermission('shift.view_all')) {
            $query->when($request->integer('user_id'), fn ($q, $userId) => $q->where('user_id', $userId));
        } else {
            $query->where('user_id', $user->id);
        }

        $rows = $query->orderBy('opened_at')->get()->map(fn (Shift $shift) => [
            $shift->user?->name ?? '-',
            $shift->opened_at?->format('Y-m-d H:i'),
            $shift->closed_at?->format('Y-m-d H:i') ?? 'Masih berjalan',
            $shift->opening_cash,
            $shift->expected_cash ?? 0,
            $shift->closing_cash ?? 0,
            $shift->variance ?? 0,
        ])->all();

        return ExcelExport::download(
            'riwayat-shift-'.now()->format('Ymd-His').'.xlsx',
            'Riwayat Shift',
            [
                ['header' => 'Kasir', 'width' => 22],
                ['header' => 'Dibuka', 'width' => 18],
                ['header' => 'Ditutup', 'width' => 18],
                ['header' => 'Modal Awal', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Kas Seharusnya', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Kas Dihitung', 'width' => 16, 'format' => '#,##0'],
                ['header' => 'Selisih', 'width' => 14, 'format' => '#,##0;[Red]-#,##0'],
            ],
            $rows,
        );
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opening_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        if ($request->user()->activeShift()) {
            return back()->withErrors(['shift' => 'Masih ada shift aktif. Tutup dulu shift sebelumnya.']);
        }

        $otherOpen = Shift::query()
            ->with('user')
            ->whereNull('closed_at')
            ->where('user_id', '!=', $request->user()->id)
            ->latest('opened_at')
            ->first();

        if ($otherOpen) {
            $owner = $otherOpen->user?->name ?? 'pengguna lain';
            $message = "Shift sedang dibuka oleh {$owner} sejak {$otherOpen->opened_at->format('d/m/Y H:i')} dan belum ditutup. "
                .($request->user()->hasPermission('shift.view_all')
                    ? 'Tutup shift tersebut terlebih dahulu dari halaman ini.'
                    : 'Minta owner/SPV menutup shift tersebut terlebih dahulu.');

            return back()->withErrors(['shift' => $message]);
        }

        Shift::create([
            'user_id' => $request->user()->id,
            'opening_cash' => $data['opening_cash'],
            'opened_at' => now(),
        ]);

        ActivityLogger::log('shift_opened', 'Shift dibuka dengan modal Rp'.number_format($data['opening_cash'], 0, ',', '.'));

        return back()->with('success', 'Shift dibuka.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'closing_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        $shift = $request->user()->activeShift();
        if (! $shift) {
            return back()->withErrors(['shift' => 'Tidak ada shift aktif.']);
        }

        $openOrders = $shift->orders()->where('status', 'open')->count();
        if ($openOrders > 0) {
            return back()->withErrors(['shift' => "Masih ada {$openOrders} order terbuka. Selesaikan dulu semua open bill sebelum menutup shift."]);
        }

        $cashIn = (int) Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.shift_id', $shift->id)
            ->where('orders.status', 'paid')
            ->where('payments.method', 'cash')
            ->sum('payments.amount');

        $expected = (int) $shift->opening_cash + $cashIn;
        $closing = (int) $data['closing_cash'];

        $shift->update([
            'expected_cash' => $expected,
            'closing_cash' => $closing,
            'variance' => $closing - $expected,
            'closed_at' => now(),
        ]);

        ActivityLogger::log('shift_closed', 'Shift ditutup. Selisih Rp'.number_format($closing - $expected, 0, ',', '.'), $shift);

        return back()->with('success', 'Shift ditutup. Selisih kas Rp'.number_format($closing - $expected, 0, ',', '.').'.');
    }

    /**
     * Owner/SPV menutup shift milik kasir lain yang masih terbuka.
     */
    public function closeOther(Request $request, Shift $shift): RedirectResponse
    {
        $data = $request->validate([
            'closing_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        $shift->loadMissing('user');

        if ($shift->closed_at !== null) {
            return back()->withErrors(['shift' => 'Shift ini sudah ditutup.']);
        }

        $openOrders = $shift->orders()->where('status', 'open')->count();
        if ($openOrders > 0) {
            return back()->withErrors(['shift' => "Masih ada {$openOrders} order terbuka pada shift ini. Selesaikan dulu semua open bill sebelum menutup shift."]);
        }

        $cashIn = (int) Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.shift_id', $shift->id)
            ->where('orders.status', 'paid')
            ->where('payments.method', 'cash')
            ->sum('payments.amount');

        $expected = (int) $shift->opening_cash + $cashIn;
        $closing = (int) $data['closing_cash'];
        $ownerName = $shift->user?->name ?? 'Kasir';

        $shift->update([
            'expected_cash' => $expected,
            'closing_cash' => $closing,
            'variance' => $closing - $expected,
            'closed_at' => now(),
            'closed_approved_by' => $request->user()->id,
        ]);

        ActivityLogger::log(
            'shift_closed_other',
            "Shift {$ownerName} ditutup oleh {$request->user()->name}. Selisih Rp".number_format($closing - $expected, 0, ',', '.'),
            $shift
        );

        return back()->with('success', "Shift {$ownerName} ditutup. Selisih kas Rp".number_format($closing - $expected, 0, ',', '.').'.');
    }
}
