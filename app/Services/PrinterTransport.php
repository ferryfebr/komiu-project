<?php

namespace App\Services;

use App\Models\Printer;
use RuntimeException;

class PrinterTransport
{
    /**
     * Kirim payload ESC/POS (base64) ke printer lewat raw TCP (port default 9100).
     *
     * @param  int  $timeout  detik
     */
    public function sendRaw(Printer $printer, string $payloadBase64, int $timeout = 3): void
    {
        $bytes = base64_decode($payloadBase64, true);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Payload ESC/POS tidak valid.');
        }

        if (blank($printer->ip)) {
            throw new RuntimeException("Printer {$printer->name} belum punya IP.");
        }

        $host = $printer->ip;
        $port = $printer->port ?: 9100;

        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);

        if (! $socket) {
            throw new RuntimeException("Gagal konek {$host}:{$port} ({$errno}) {$errstr}");
        }

        stream_set_timeout($socket, $timeout);

        try {
            $written = @fwrite($socket, $bytes);
            if ($written === false || $written < strlen($bytes)) {
                throw new RuntimeException("Data terkirim tidak lengkap ke {$host}:{$port}.");
            }
        } finally {
            @fclose($socket);
        }
    }

    /**
     * Cek ketersediaan port printer (untuk heartbeat / test koneksi).
     */
    public function probe(Printer $printer, int $timeout = 2): bool
    {
        if (blank($printer->ip)) {
            return false;
        }

        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($printer->ip, $printer->port ?: 9100, $errno, $errstr, $timeout);

        if ($socket) {
            @fclose($socket);

            return true;
        }

        return false;
    }
}
