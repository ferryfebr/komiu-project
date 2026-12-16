<?php

namespace App\Console\Commands;

use App\Services\StorageGuard;
use Illuminate\Console\Command;

class AutoCleanCommand extends Command
{
    protected $signature = 'komiu:autoclean';

    protected $description = 'Memangkas data lama (log aktivitas & transaksi final) sesuai batas retensi agar storage tidak penuh';

    public function handle(StorageGuard $guard): int
    {
        $result = $guard->run();

        $this->info(sprintf(
            'Auto-clean selesai. Log dihapus: %d, transaksi dihapus: %d, shift dihapus: %d, failed job dihapus: %d, payload dikosongkan: %d, ringkasan harian: %d',
            $result['logs_removed'],
            $result['orders_removed'],
            $result['shifts_removed'],
            $result['failed_jobs_removed'],
            $result['payloads_cleared'],
            $result['summaries'],
        ));

        return self::SUCCESS;
    }
}
