<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\CashWithdrawal;
use App\Services\ActivityLogger;
use App\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashController extends Controller
{
    public function __construct(private readonly CashService $cash) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $account = CashAccount::main();
        $canApprove = $user->hasPermission('cash.approve');
        $canRecord = $user->hasPermission('cash.record');
        $isFullViewer = $canRecord || $canApprove;

        $date = $request->query('date');
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = now()->toDateString();
        }

        $transactions = $isFullViewer
            ? CashTransaction::query()
                ->with('user')
                ->whereDate('occurred_at', $date)
                ->latest('id')
                ->limit(100)
                ->get()
            : collect();

        $withdrawals = CashWithdrawal::query()
            ->with(['requester', 'approver', 'rejector'])
            ->when(! $isFullViewer, fn ($q) => $q->where('requested_by', $user->id))
            ->latest('id')
            ->limit(30)
            ->get();

        $withdrawalTotal = $withdrawals->where('status', 'pending')->sum('amount');
        $todayTransactions = $transactions->filter(fn ($transaction) => $transaction->occurred_at?->isToday());
        $todayIn = (int) $todayTransactions->where('direction', 'in')->sum('amount');
        $todayOut = (int) $todayTransactions->where('direction', 'out')->sum('amount');

        return view('cash.index', compact(
            'account', 'transactions', 'withdrawals', 'date', 'canApprove', 'canRecord', 'isFullViewer', 'withdrawalTotal', 'todayIn', 'todayOut'
        ));
    }

    public function storeWithdrawal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'reason' => ['required', 'string', 'min:3', 'max:160'],
        ]);

        $withdrawal = CashWithdrawal::create([
            'requested_by' => $request->user()->id,
            'amount' => (int) $data['amount'],
            'reason' => trim($data['reason']),
            'status' => 'pending',
        ]);

        ActivityLogger::log('cash_withdrawal_requested', 'Pengajuan ambil kas Rp'.number_format($withdrawal->amount, 0, ',', '.'), $withdrawal, [
            'reason' => $withdrawal->reason,
        ]);

        return back()->with('success', 'Pengajuan ambil kas dikirim. Menunggu persetujuan owner.');
    }

    public function approve(Request $request, CashWithdrawal $withdrawal): RedirectResponse
    {
        $this->cash->approveWithdrawal($withdrawal, $request->user());

        ActivityLogger::log('cash_withdrawal_approved', 'Ambil kas Rp'.number_format($withdrawal->amount, 0, ',', '.').' disetujui', $withdrawal);

        return back()->with('success', 'Pengajuan disetujui. Saldo kas berkurang Rp'.number_format($withdrawal->amount, 0, ',', '.').'.');
    }

    public function reject(Request $request, CashWithdrawal $withdrawal): RedirectResponse
    {
        $data = $request->validate([
            'rejected_reason' => ['required', 'string', 'min:3', 'max:160'],
        ]);

        $this->cash->rejectWithdrawal($withdrawal, $request->user(), $data['rejected_reason']);

        ActivityLogger::log('cash_withdrawal_rejected', 'Ambil kas #'.$withdrawal->id.' ditolak', $withdrawal, [
            'reason' => $data['rejected_reason'],
        ]);

        return back()->with('success', 'Pengajuan ambil kas ditolak.');
    }

    public function manual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'category' => ['nullable', 'string', 'max:40'],
            'description' => ['required', 'string', 'min:3', 'max:160'],
        ]);

        $description = trim($data['description']);
        $category = trim((string) ($data['category'] ?? '')) ?: 'Manual';

        if ($data['direction'] === 'in') {
            $this->cash->recordIn((int) $data['amount'], $category, $description, $request->user(), 'manual');
        } else {
            $this->cash->recordOut((int) $data['amount'], $category, $description, $request->user(), 'manual');
        }

        ActivityLogger::log(
            'cash_manual_recorded',
            ($data['direction'] === 'in' ? 'Kas masuk' : 'Kas keluar').' Rp'.number_format((int) $data['amount'], 0, ',', '.').': '.$description
        );

        return back()->with('success', 'Catatan kas disimpan.');
    }
}
