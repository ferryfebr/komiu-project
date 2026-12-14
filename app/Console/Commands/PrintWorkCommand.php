<?php

namespace App\Console\Commands;

use App\Services\PrintWorker;
use Illuminate\Console\Command;

class PrintWorkCommand extends Command
{
    protected $signature = 'print:work
        {--once : Proses satu putaran lalu keluar (untuk cron/jadwal)}
        {--heartbeat : Sekaligus perbarui status online/offline printer}
        {--sleep=3 : Detik jeda antar putaran pada mode loop}
        {--limit=20 : Jumlah maksimum job per putaran}';

    protected $description = 'Worker cetak: ambil job pending, kirim ke printer kasir/dapur, kelola retry.';

    public function handle(PrintWorker $worker): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $sleep = max(1, (int) $this->option('sleep'));

        if ($this->option('once')) {
            $this->tick($worker, $limit);

            return self::SUCCESS;
        }

        $this->info("Print worker aktif (limit {$limit}, jeda {$sleep}s). Tekan Ctrl+C untuk berhenti.");

        while (true) {
            $this->tick($worker, $limit);
            sleep($sleep);
        }
    }

    private function tick(PrintWorker $worker, int $limit): void
    {
        $worker->releaseExpired();

        if ($this->option('heartbeat')) {
            $worker->heartbeat();
        }

        $summary = $worker->run('cli:'.gethostname(), $limit);

        if (array_sum($summary) > 0) {
            $this->line(sprintf(
                '[%s] tercetak: %d, gagal: %d, retry: %d',
                now()->format('H:i:s'),
                $summary['printed'],
                $summary['failed'],
                $summary['skipped'],
            ));
        }
    }
}
