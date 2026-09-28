<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class OfferComparisonExcelWriter
{
    /**
     * @param  array{lines: list<array<string, mixed>>, total?: float}  $composed
     */
    public function write(OfferComparison $comparison, array $composed, string $sheetTitle = 'Predmer'): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle($comparison->title ?: 'Analiza ponuda')
            ->setCreator('Collision');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle !== '' ? $sheetTitle : 'Predmer', 0, 31));

        $title = $comparison->title ?: 'Predmer';
        $total = $composed['total'] ?? null;
        $sheet->setCellValue('A1', $title.($total !== null ? ' — ukupno '.$total : ''));
        $sheet->mergeCells('A1:J1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $headers = ['R.br', 'Šifra', 'Opis', 'JM', 'Količina', 'Jedinična cena', 'Ukupno', 'Isporuka', 'Izvor', 'Oznaka'];
        foreach ($headers as $i => $header) {
            $sheet->setCellValueByColumnAndRow($i + 1, 2, $header);
        }

        $sheet->getStyle('A2:J2')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E9ECEF'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $row = 3;
        $rb = 1;
        foreach ($composed['lines'] ?? [] as $line) {
            if (empty($line['included'])) {
                continue;
            }
            $sheet->setCellValueByColumnAndRow(1, $row, $line['redni_broj'] ?: $rb);
            $sheet->setCellValueByColumnAndRow(2, $row, $line['sifra'] ?: '');
            $sheet->setCellValueByColumnAndRow(3, $row, $line['opis'] ?: '');
            $sheet->setCellValueByColumnAndRow(4, $row, $line['jm'] ?: '');
            $sheet->setCellValueByColumnAndRow(5, $row, $line['kolicina']);
            $sheet->setCellValueByColumnAndRow(6, $row, $line['cena']);
            $sheet->setCellValueByColumnAndRow(7, $row, $line['ukupno']);
            $sheet->setCellValueByColumnAndRow(8, $row, $line['isporuka'] ?: '');
            $sheet->setCellValueByColumnAndRow(9, $row, $line['source'] ?: '');
            $sheet->setCellValueByColumnAndRow(10, $row, $line['oznaka'] ?? '');
            $row++;
            $rb++;
        }

        $lastData = max(3, $row - 1);
        $sheet->getStyle('E3:G'.$lastData)
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet->getStyle('A2:J'.max(2, $row - 1))
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getColumnDimension('C')->setAutoSize(false);
        $sheet->getColumnDimension('C')->setWidth(48);

        $tmp = tempnam(sys_get_temp_dir(), 'oc_predmer_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $spreadsheet->disconnectWorksheets();

        return $tmp;
    }
}
