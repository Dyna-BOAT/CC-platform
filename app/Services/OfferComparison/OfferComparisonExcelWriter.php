<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Support\OfferPriceFormat;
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

        $withMargin = array_key_exists('margin_percent', $composed);
        $margin = $withMargin ? (float) $composed['margin_percent'] : 0.0;
        $factor = 1 + ($margin / 100);
        $priceFormat = OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
        $lastCol = $withMargin ? 'L' : 'J';

        $title = $comparison->title ?: 'Predmer';
        $total = $composed['total'] ?? null;
        $marginLabel = $withMargin ? ' — marža '.$margin.'%' : '';
        $sheet->setCellValue('A1', $title.$marginLabel.($total !== null ? ' — ukupno '.$total : ''));
        $sheet->mergeCells('A1:'.$lastCol.'1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $headers = $withMargin
            ? ['R.br', 'Šifra', 'Opis', 'JM', 'Količina', 'Jedinična cena', 'Marža %', 'Cena sa maržom', 'Ukupno', 'Isporuka', 'Izvor', 'Oznaka']
            : ['R.br', 'Šifra', 'Opis', 'JM', 'Količina', 'Jedinična cena', 'Ukupno', 'Isporuka', 'Izvor', 'Oznaka'];
        foreach ($headers as $i => $header) {
            $sheet->setCellValueByColumnAndRow($i + 1, 2, $header);
        }

        $sheet->getStyle('A2:'.$lastCol.'2')->applyFromArray([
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
            if ($withMargin) {
                $base = $line['cena'] !== null && $line['cena'] !== '' ? (float) $line['cena'] : null;
                $priced = $base !== null ? OfferPriceFormat::round($base * $factor, $priceFormat) : null;
                $qty = $line['kolicina'] !== null && $line['kolicina'] !== '' ? (float) $line['kolicina'] : null;
                $ukupno = ($qty !== null && $priced !== null)
                    ? OfferPriceFormat::round($qty * $priced, $priceFormat)
                    : ($line['ukupno'] !== null && $line['ukupno'] !== '' ? OfferPriceFormat::round((float) $line['ukupno'] * $factor, $priceFormat) : null);
                $sheet->setCellValueByColumnAndRow(6, $row, $base);
                $sheet->setCellValueByColumnAndRow(7, $row, $margin);
                $sheet->setCellValueByColumnAndRow(8, $row, $priced);
                $sheet->setCellValueByColumnAndRow(9, $row, $ukupno);
                $sheet->setCellValueByColumnAndRow(10, $row, $line['isporuka'] ?: '');
                $sheet->setCellValueByColumnAndRow(11, $row, $line['source'] ?: '');
                $sheet->setCellValueByColumnAndRow(12, $row, $line['oznaka'] ?? '');
            } else {
                $sheet->setCellValueByColumnAndRow(6, $row, $line['cena']);
                $sheet->setCellValueByColumnAndRow(7, $row, $line['ukupno']);
                $sheet->setCellValueByColumnAndRow(8, $row, $line['isporuka'] ?: '');
                $sheet->setCellValueByColumnAndRow(9, $row, $line['source'] ?: '');
                $sheet->setCellValueByColumnAndRow(10, $row, $line['oznaka'] ?? '');
            }
            $row++;
            $rb++;
        }

        $lastData = max(3, $row - 1);
        foreach ($withMargin ? ['E3:F'.$lastData, 'H3:I'.$lastData] : ['E3:G'.$lastData] as $moneyRange) {
            $sheet->getStyle($moneyRange)
                ->getNumberFormat()
                ->setFormatCode(OfferPriceFormat::excelCode($priceFormat));
        }
        $sheet->getStyle('A2:'.$lastCol.max(2, $row - 1))
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        foreach (range('A', $lastCol) as $col) {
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
