<?php

namespace App\Observers;

use App\Models\CashTransaction;

class CashTransactionObserver
{
    public function updating(CashTransaction $transaction): bool
    {
        return false;
    }

    public function deleting(CashTransaction $transaction): bool
    {
        return false;
    }
}
