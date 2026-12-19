<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Printer;
use App\Models\Setting;

class PrintFormatter
{
    public function __construct(private readonly Printer $printer) {}

    public static function for(Printer $printer): self
    {
        return new self($printer);
    }

    public function kitchen(Order $order, iterable $items, string $type = 'kitchen', ?string $station = null): string
    {
        $station = $station ?? $this->printer->station;
        $items = is_array($items) ? $items : iterator_to_array($items);
        $serviceTypes = collect($items)
            ->map(fn ($item) => $item->service_type ?: $order->type)
            ->unique()
            ->values();
        $mixedService = $serviceTypes->count() > 1;
        $headerService = $mixedService ? 'CAMPURAN' : strtoupper((string) ($serviceTypes->first() ?? $order->type));

        // Font tiket dapur 2x (lebar & tinggi), jadi kapasitas karakter per baris menjadi setengah.
        $width = $this->kitchenWidth();
        $sep = str_repeat('=', $width);
        $thin = str_repeat('-', $width);

        $title = match ($type) {
            'kitchen_add' => '*** TAMBAHAN ***',
            'void' => '*** BATAL ***',
            default => $station === 'bar' ? 'BAR' : 'DAPUR',
        };

        $out = [];
        $push = function (array $segments) use (&$out, $width) {
            foreach ($this->wrapSegments($segments, $width) as $line) {
                $out[] = $line;
            }
        };
        $addPlain = fn (string $text, bool $bold = false) => $push([[$text, $bold]]);

        $addPlain($sep, true);
        $addPlain($title, true);
        $addPlain($order->opened_at?->format('d/m H:i') ?? now()->format('d/m H:i'));
        $labelHeading = $order->table_label
            ? 'MEJA '.$order->table_label
            : ($order->queue_no ? 'ANTRIAN '.$order->queue_no : 'ORDER');
        $addPlain($labelHeading.'  '.$headerService);
        $addPlain($order->order_no);
        if ($order->customer_name) {
            $addPlain('PELANGGAN: '.strtoupper($this->clean($order->customer_name)));
        }
        $addPlain($sep, true);

        foreach ($items as $item) {
            $name = strtoupper($this->clean($item->name_snapshot));
            $label = $item->kitchen_label ?? ($type === 'kitchen_add' ? 'PENAMBAHAN' : null);

            $segments = [[$item->qty.'   '.$name, false]];
            if ($label) {
                $segments[] = [' - ', false];
                $segments[] = [strtoupper($label), true];
            }
            if ($mixedService) {
                $serviceLabel = ($item->service_type ?: $order->type) === 'takeaway' ? 'TAKE AWAY' : 'DINE IN';
                $segments[] = [' ['.$serviceLabel.']', true];
            }
            $push($segments);

            if ($item->note) {
                $addPlain('>> '.strtoupper($this->clean($item->note)));
            }

            foreach ($item->modifiers ?? [] as $modifier) {
                if ($modifier->option?->is_default) {
                    continue;
                }

                $addPlain('+ '.strtoupper($this->clean($modifier->short_label)));
            }
        }

        $addPlain($thin);
        $addPlain('Kasir: '.$this->clean($order->cashier?->name ?? '-'));
        $addPlain($sep, true);

        return $this->kitchenPayload($out);
    }

    private function kitchenWidth(): int
    {
        // Lebar efektif saat font 2x = setengah lebar normal.
        return max(16, intdiv($this->width(), 2));
    }

    /**
     * Bungkus beberapa segmen [teks, bold] ke lebar tertentu tanpa memutus kata
     * (kecuali kata lebih panjang dari lebar).
     *
     * @param  array<int, array{0:string,1:bool}>  $segments
     * @return array<int, array<int, array{0:string,1:bool}>>
     */
    private function wrapSegments(array $segments, int $width): array
    {
        $lines = [];
        $cur = [];
        $curLen = 0;

        $flush = function () use (&$lines, &$cur, &$curLen) {
            if ($curLen > 0 || $cur) {
                $lines[] = $cur;
            }
            $cur = [];
            $curLen = 0;
        };

        foreach ($segments as $segment) {
            [$text, $bold] = $segment;
            $words = preg_split('/(\s+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

            foreach ($words as $word) {
                if ($word === '') {
                    continue;
                }

                $len = strlen($word);

                if ($len > $width) {
                    $flush();
                    $chunks = str_split($word, $width);
                    $last = count($chunks) - 1;
                    foreach ($chunks as $i => $chunk) {
                        if ($i < $last) {
                            $lines[] = [[$chunk, $bold]];
                        } else {
                            $cur = [[$chunk, $bold]];
                            $curLen = strlen($chunk);
                        }
                    }

                    continue;
                }

                if ($curLen + $len > $width) {
                    $flush();

                    if (trim($word) === '') {
                        continue;
                    }
                }

                $cur[] = [$word, $bold];
                $curLen += $len;
            }
        }

        $flush();

        return $lines ?: [[['', false]]];
    }

    /**
     * @param  array<int, array<int, array{0:string,1:bool}>>  $lines
     */
    private function kitchenPayload(array $lines): string
    {
        $bytes = "\x1B\x40";        // ESC @ init
        $bytes .= "\x1D\x21\x11";   // GS ! double width + double height (font 2x)

        foreach ($lines as $segments) {
            $line = '';
            foreach ($segments as $segment) {
                [$text, $bold] = $segment;
                $line .= $bold ? "\x1B\x45\x01".$text."\x1B\x45\x00" : $text;
            }
            $bytes .= $line."\n";
        }

        $bytes .= "\x1D\x21\x00";           // GS ! reset ukuran
        $bytes .= "\n\n\n\n\x1D\x56\x00";   // feed + full cut

        return base64_encode($bytes);
    }

    public function receipt(Order $order, iterable $items, iterable $payments, bool $copy = false): string
    {
        $width = $this->width();
        $address = $this->clean(Setting::get('outlet_address', ''));
        $payments = is_array($payments) ? $payments : iterator_to_array($payments);
        $items = is_array($items) ? $items : iterator_to_array($items);
        $mixedService = collect($items)
            ->map(fn ($item) => $item->service_type ?: $order->type)
            ->unique()
            ->count() > 1;

        $bytes = "\x1B\x40"; // ESC @ init

        // Logo hitam-putih di tengah bila tersedia.
        $logoPath = public_path('komiu-logo-print.png');
        if (! is_file($logoPath)) {
            $logoPath = base_path('komiu-logo-print.png');
        }
        if (! is_file($logoPath)) {
            $logoPath = public_path('logobw.png');
        }
        if (! is_file($logoPath)) {
            $logoPath = base_path('logobw.png');
        }
        if (is_file($logoPath)) {
            $logoWidth = min(576, max(128, (int) round($width * 12 * 0.6864)));
            $bytes .= "\x1B\x61\x01"; // center
            $bytes .= EscposLogo::raster($logoPath, $logoWidth, 150);
            $bytes .= "\n";
        }

        $lines = [];

        // Nama outlet di bawah logo.
        $outletName = $this->clean(Setting::get('outlet_name', 'Komiu Project'));
        if ($outletName !== '') {
            $lines[] = ["\x1B\x61\x01".$this->center(strtoupper($outletName), $width), false];
        }

        // Alamat outlet di bawah nama.
        foreach ($this->wrap($address, $width) as $addrLine) {
            if ($addrLine !== '') {
                $lines[] = ["\x1B\x61\x01".$this->center($addrLine, $width), false];
            }
        }
        $lines[] = [str_repeat('-', $width), false];

        // Info transaksi: id pesanan, tanggal, nama customer.
        $dateLine = $order->opened_at?->format('d/m/Y') ?? now()->format('d/m/Y');
        $timeLine = $order->opened_at?->format('H:i') ?? now()->format('H:i');
        $lines[] = ['No. Pesanan : '.$order->order_no, false];
        $lines[] = ['Tanggal     : '.$dateLine.' '.$timeLine, false];
        $lines[] = ['Customer    : '.($order->customer_name ? $this->clean($order->customer_name) : '-'), false];
        if ($order->table_label) {
            $lines[] = ['Meja        : '.$this->clean($order->table_label), false];
        }
        if ($order->queue_no && ($mixedService || ! $order->table_label || $order->type === 'takeaway')) {
            $lines[] = ['Antrian     : '.$this->clean($order->queue_no), false];
        }
        $lines[] = [str_repeat('-', $width), false];

        // Item.
        $qtyTotal = 0;
        foreach ($items as $item) {
            $qtyTotal += (int) $item->qty;
            $name = $this->clean($item->name_snapshot);
            if ($mixedService) {
                $serviceLabel = ($item->service_type ?: $order->type) === 'takeaway' ? 'TAKE AWAY' : 'DINE IN';
                $name .= ' ['.$serviceLabel.']';
            }
            $price = number_format($item->lineTotal(), 0, ',', '.');
            foreach ($this->itemLines($item->qty.' x '.$name, $price) as $itemLine) {
                $lines[] = [$itemLine, false];
            }
            if ($item->note) {
                $lines[] = ['   * '.$this->clean($item->note), false];
            }

            foreach ($item->modifiers ?? [] as $modifier) {
                $delta = (int) $modifier->price_delta;

                if ($delta === 0) {
                    continue;
                }

                $sign = $delta > 0 ? '+' : '-';
                $lines[] = ['   '.$sign.' '.$this->clean($modifier->short_label).' '.number_format(abs($delta), 0, ',', '.'), false];
            }
        }

        $lines[] = [str_repeat('-', $width), false];
        $lines[] = [$this->twoCol('Total Qty', (string) $qtyTotal), false];
        $lines[] = [$this->twoCol('Sub Total', number_format($order->subtotal, 0, ',', '.')), false];
        if ((int) $order->discount_amount > 0) {
            $lines[] = [$this->twoCol('Diskon', '-'.number_format((int) $order->discount_amount, 0, ',', '.')), false];
            if (filled($order->discount_reason)) {
                foreach ($this->wrap('  '.$this->clean($order->discount_reason), $width) as $reasonLine) {
                    $lines[] = [$reasonLine, false];
                }
            }
        }
        $lines[] = [$this->twoCol('TOTAL', number_format($order->total, 0, ',', '.')), false, true];

        $methodKey = $payments ? (string) ($payments[0]->method ?? 'cash') : 'cash';
        $methodLabel = match ($methodKey) {
            'cash' => 'Tunai',
            'qris' => 'QRIS',
            'card' => 'Kartu',
            'debit' => 'Debit',
            'transfer' => 'Transfer',
            default => strtoupper($methodKey),
        };
        $paidAmount = $payments ? array_sum(array_map(fn ($p) => (int) $p->amount, $payments)) : $order->total;
        if ($payments && $methodKey === 'cash') {
            $cashReceived = array_sum(array_map(fn ($p) => (int) ($p->cash_received ?? 0), $payments));
            if ($cashReceived > 0) {
                $paidAmount = $cashReceived;
            }
        }
        $lines[] = [$this->twoCol('Pembayaran', $methodLabel), false];
        $lines[] = [$this->twoCol('Bayar', number_format($paidAmount, 0, ',', '.')), false];

        $change = $payments ? array_sum(array_map(fn ($p) => (int) ($p->change_amount ?? 0), $payments)) : 0;
        if ($change > 0) {
            $lines[] = [$this->twoCol('Kembali', number_format($change, 0, ',', '.')), false];
        }

        $statusLabel = match ($order->status) {
            'paid' => 'LUNAS',
            'void' => 'BATAL',
            'open' => 'TERBUKA',
            default => strtoupper((string) $order->status),
        };
        $lines[] = ['Status: '.$statusLabel, false];
        $lines[] = [str_repeat('-', $width), false];

        // Footer: ucapan terima kasih (bila diisi) + nama kasir.
        $footer = $this->clean(Setting::get('receipt_footer', ''));
        if ($footer !== '') {
            $lines[] = ["\x1B\x61\x01".$this->center($footer, $width), false];
        }
        $lines[] = ["\x1B\x61\x01".$this->center('Kasir: '.$this->clean($order->cashier?->name ?? '-'), $width), false];
        $lines[] = ["\x1B\x61\x01".$this->center('created by MasakSeni', $width), false];

        if ($copy) {
            $lines[] = ["\x1B\x61\x01\x1B\x45\x01".$this->center('*** SALINAN ***', $width)."\x1B\x45\x00", false];
        }

        foreach ($lines as $entry) {
            [$text, $bold] = [$entry[0], $entry[count($entry) - 1] === true];
            if ($bold) {
                $bytes .= "\x1B\x45\x01".$text."\x1B\x45\x00\n";
            } else {
                $bytes .= "\x1B\x61\x00".$text."\n";
            }
        }

        $bytes .= "\n\n\n\n\x1D\x56\x00"; // feed + full cut

        return base64_encode($bytes);
    }

    public function test(): string
    {
        $width = $this->width();
        $lines = [
            str_repeat('=', $width),
            $this->center('TEST PRINT', $width),
            $this->center(strtoupper($this->clean($this->printer->name)), $width),
            $this->center(now()->format('d/m/Y H:i:s'), $width),
            $this->center('Printer siap digunakan', $width),
            str_repeat('=', $width),
        ];

        return $this->payload($lines, cut: true);
    }

    /**
     * Bangun payload ESC/POS (base64). ESC @ init, ESC E bold opsional,
     * GS V auto-cut opsional.
     */
    private function payload(array $lines, bool $cut = false, bool $bold = false): string
    {
        $text = implode("\n", $lines)."\n\n\n\n";

        $bytes = "\x1B\x40"; // ESC @ init
        if ($bold) {
            $bytes .= "\x1B\x45\x01"; // ESC E 1 bold on
        }
        $bytes .= $text;
        if ($bold) {
            $bytes .= "\x1B\x45\x00"; // ESC E 0 bold off
        }
        if ($cut) {
            $bytes .= "\x1D\x56\x00"; // GS V 0 full cut
        }

        return base64_encode($bytes);
    }

    private function width(): int
    {
        return max(32, (int) ($this->printer->chars_per_line ?: 48));
    }

    private function center(string $text, int $width): string
    {
        return str_pad(substr($text, 0, $width), $width, ' ', STR_PAD_BOTH);
    }

    private function twoCol(string $left, string $right): string
    {
        $left = substr($left, 0, $this->width() - strlen($right) - 1);
        $spaces = max(1, $this->width() - strlen($left) - strlen($right));

        return $left.str_repeat(' ', $spaces).$right;
    }

    /**
     * Baris item dengan nama panjang yang dibungkus ke baris berikutnya
     * (tidak dipotong), harga tetap di baris pertama.
     *
     * @return array<int, string>
     */
    private function itemLines(string $left, string $right): array
    {
        $width = $this->width();
        $firstLimit = max(8, $width - strlen($right) - 1);
        $chunks = $this->wrapFirst($left, $firstLimit, $width - 2);

        $first = array_shift($chunks) ?? '';
        $out = [$this->twoCol($first, $right)];

        foreach ($chunks as $chunk) {
            $out[] = '  '.$chunk;
        }

        return $out;
    }

    /**
     * Bungkus teks: baris pertama dibatasi $firstLimit, sisanya $restLimit.
     * Kata yang lebih panjang dari lebar akan dipatahkan (isi tetap utuh).
     *
     * @return array<int, string>
     */
    private function wrapFirst(string $text, int $firstLimit, int $restLimit): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $out = [];
        $cur = '';
        $limit = $firstLimit;

        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            while (strlen($word) > $limit) {
                if ($cur !== '') {
                    $out[] = $cur;
                    $cur = '';
                    $limit = $restLimit;
                }
                $out[] = substr($word, 0, $limit);
                $word = substr($word, $limit);
                $limit = $restLimit;
            }

            if ($cur === '') {
                $cur = $word;
            } elseif (strlen($cur) + 1 + strlen($word) <= $limit) {
                $cur .= ' '.$word;
            } else {
                $out[] = $cur;
                $cur = $word;
                $limit = $restLimit;
            }
        }

        if ($cur !== '') {
            $out[] = $cur;
        }

        return $out ?: [''];
    }

    /**
     * @return array<int, string>
     */
    private function wrap(string $text, int $width): array
    {
        $text = trim($text);
        if ($text === '') {
            return [''];
        }

        return explode("\n", wordwrap($text, max(8, $width), "\n", true));
    }

    private function clean(?string $text): string
    {
        $text = preg_replace('/[^\x20-\x7E]/u', '', (string) $text) ?? '';

        return trim(substr($text, 0, 120));
    }
}
