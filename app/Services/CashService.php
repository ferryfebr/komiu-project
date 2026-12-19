<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\CashWithdrawal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashService
{
    public function recordIn(int $amount, string $category, string $description, ?User $user = null, ?string $referenceType = null, ?int $referenceId = null, ?Carbon $occurredAt = null): CashTransaction
    {
        return $this->record('in', $amount, $category, $description, $user, $referenceType, $referenceId, $occurredAt);
    }

    public function recordOut(int $amount, string $category, string $description, ?User $user = null, ?string $referenceType = null, ?int $referenceId = null, ?Carbon $occurredAt = null): CashTransaction
    {
        return $this->record('out', $amount, $category, $description, $user, $referenceType, $referenceId, $occurredAt);
    }

    private function record(string $direction, int $amount, string $category, string $description, ?User $user, ?string $referenceType, ?int $referenceId, ?Carbon $occurredAt): CashTransaction
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal kas harus lebih dari 0.']);
        }

        return DB::transaction(function () use ($direction, $amount, $category, $description, $user, $referenceType, $referenceId, $occurredAt) {
            $account = CashAccount::main();
            $account = CashAccount::query()->lockForUpdate()->findOrFail($account->id);

            $newBalance = (int) $account->balance + ($direction === 'in' ? $amount : -$amount);
            $account->update(['balance' => $newBalance]);

            return CashTransaction::create([
                'cash_account_id' => $account->id,
                'direction' => $direction,
                'amount' => $amount,
                'category' => $category,
                'description' => mb_substr($description, 0, 255),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'balance_after' => $newBalance,
                'created_by' => $user?->id,
                'occurred_at' => $occurredAt ?? now(),
            ]);
        });
    }

    public function approveWithdrawal(CashWithdrawal $withdrawal, User $actor): CashWithdrawal
    {
        return DB::transaction(function () use ($withdrawal, $actor) {
            $locked = CashWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['withdrawal' => 'Pengajuan ini sudah diproses.']);
            }

            $account = CashAccount::main();
            $account = CashAccount::query()->lockForUpdate()->findOrFail($account->id);

            if ((int) $account->balance < (int) $locked->amount) {
                throw ValidationException::withMessages(['withdrawal' => 'Saldo kas tidak cukup untuk menyetujui pengajuan ini.']);
            }

            $this->recordOut(
                (int) $locked->amount,
                'Ambil kas',
                'Ambil kas: '.$locked->reason,
                $actor,
                'cash_withdrawal',
                $locked->id,
            );

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function rejectWithdrawal(CashWithdrawal $withdrawal, User $actor, string $reason): CashWithdrawal
    {
        $locked = CashWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

        if ($locked->status !== 'pending') {
            throw ValidationException::withMessages(['withdrawal' => 'Pengajuan ini sudah diproses.']);
        }

        $locked->update([
            'status' => 'rejected',
            'rejected_by' => $actor->id,
            'rejected_reason' => mb_substr(trim($reason), 0, 160),
            'rejected_at' => now(),
        ]);

        return $locked->fresh();
    }
}
