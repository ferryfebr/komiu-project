<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelExport
{
    /**
     * @param  array<int, array{header:string, width:float, format?:string, wrap?:bool}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function download(string $filename, string $sheetTitle, array $columns, array $rows): StreamedResponse
    {
        // Export dibangun di memori; beri headroom bila diizinkan hosting.
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle, 0, 31));

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);

            $sheet->setCellValue($letter.'1', $column['header']);
            $sheet->getColumnDimension($letter)->setWidth($column['width'] ?? 18);
        }

        $rowNumber = 2;

        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->setCellValue($letter.$rowNumber, $value);
            }

            $rowNumber++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $lastRow = max(1, $rowNumber - 1);

        // Format angka hanya pada baris data yang benar-benar ada.
        // Menerapkan format ke rentang tetap (mis. 2:50000) memaksa PhpSpreadsheet
        // membuat puluhan ribu sel dan menghabiskan memori shared hosting.
        if ($lastRow >= 2) {
            foreach ($columns as $index => $column) {
                if (! empty($column['format'])) {
                    $letter = Coordinate::stringFromColumnIndex($index + 1);
                    $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                        ->getNumberFormat()
                        ->setFormatCode($column['format']);
                }
            }
        }

        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '5A3E2B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        if ($lastRow >= 1) {
            $sheet->getStyle('A1:'.$lastColumn.$lastRow)->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3D8CA']]],
            ]);
        }

        foreach ($columns as $index => $column) {
            if (! empty($column['wrap'])) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                    ->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(Alignment::VERTICAL_TOP);
            }
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$lastColumn.$lastRow);

        $writer = new Xlsx($spreadsheet);

        // Tulis dulu ke file sementara supaya bila terjadi error, tidak ada
        // byte setengah jadi yang terkirim ke browser (penyebab ERR_INVALID_RESPONSE).
        $tempFile = self::tempFile();

        try {
            $writer->save($tempFile);
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($writer, $spreadsheet);
        }

        $size = filesize($tempFile) ?: 0;

        return response()->streamDownload(function () use ($tempFile) {
            $handle = fopen($tempFile, 'rb');

            if ($handle !== false) {
                fpassthru($handle);
                fclose($handle);
            }

            @unlink($tempFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length' => (string) $size,
            'Cache-Control' => 'max-age=0, must-revalidate',
        ]);
    }

    private static function tempFile(): string
    {
        // Prioritaskan folder storage aplikasi (pasti writable di cPanel),
        // lalu jatuh ke temp sistem bila tidak tersedia.
        $dir = storage_path('app');

        if (! is_dir($dir) || ! is_writable($dir)) {
            $dir = sys_get_temp_dir();
        }

        $path = @tempnam($dir, 'nara-xlsx-');

        if ($path === false) {
            throw new \RuntimeException('Tidak bisa membuat file sementara untuk export.');
        }

        return $path;
    }
}
