<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Penulis tabel sederhana ke Excel untuk halaman monitoring:
 * judul + sub-judul + satu blok header + baris data.
 */
class SimpleTableExport
{
    public function __construct(
        protected string $judul,
        protected array $subJudul,
        protected array $headers,
        protected array $rows,
        protected array $lebarKolom = [],
    ) {}

    public function export(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $this->tulisKeSheet($spreadsheet->getActiveSheet());

        return $spreadsheet;
    }

    public function tulisKeSheet(Worksheet $sheet): void
    {
        $colorHeaderBg = 'F5F0EB';
        $colorBorder = 'C4B8A8';
        $colorHeader = '8B7355';

        // ===== JUDUL + SUB JUDUL =====
        $row = 1;
        $sheet->setCellValue("A{$row}", $this->judul);
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(14)->setColor(new Color($colorHeader));
        $row++;

        foreach ($this->subJudul as $sub) {
            $sheet->setCellValue("A{$row}", $sub);
            $sheet->getStyle("A{$row}")->getFont()->setSize(10)->setColor(new Color('8A8A8A'));
            $row++;
        }

        // ===== HEADER =====
        $headerRow = $row + 1;
        $col = 1;
        foreach ($this->headers as $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col).$headerRow, $header);
            $col++;
        }
        $lastCol = count($this->headers);
        $headerRange = 'A'.$headerRow.':'.Coordinate::stringFromColumnIndex($lastCol).$headerRow;
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colorHeaderBg);
        $sheet->getStyle($headerRange)->getFont()->setBold(true)->setSize(10)->setColor(new Color($colorHeader));
        $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle($headerRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB($colorBorder);

        // ===== DATA =====
        $dataRow = $headerRow + 1;
        foreach ($this->rows as $rowData) {
            $col = 1;
            foreach ($rowData as $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($col).$dataRow, $value);
                $col++;
            }
            $range = 'A'.$dataRow.':'.Coordinate::stringFromColumnIndex($lastCol).$dataRow;
            $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB($colorBorder);
            $dataRow++;
        }

        // ===== LEBAR KOLOM =====
        for ($col = 1; $col <= $lastCol; $col++) {
            $letter = Coordinate::stringFromColumnIndex($col);
            $sheet->getColumnDimension($letter)->setWidth($this->lebarKolom[$col - 1] ?? 14);
        }

        $sheet->freezePane('A'.($headerRow + 1));
    }

    /**
     * Simpan spreadsheet ke file temp dan kembalikan sebagai download response.
     */
    public static function downloadXlsx(Spreadsheet $spreadsheet, string $filename): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'export_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
