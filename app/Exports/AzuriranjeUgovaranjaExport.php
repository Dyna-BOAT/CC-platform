<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AzuriranjeUgovaranjaExport implements WithDrawings, WithStyles, WithEvents
{
    use Exportable;

    /** @var array<int, array<int, mixed>> */
    protected array $data;

    protected string $nazivProjekta;

    protected ?string $logo;

    protected bool $includeFinancials;

    /**
     * @param array<int, array<int, mixed>> $data
     */
    public function __construct(
        array $data,
        string $nazivProjekta,
        ?string $logo = null,
        bool $includeFinancials = false,
    ) {
        $this->data = $data;
        $this->nazivProjekta = $nazivProjekta;
        $this->logo = $logo;
        $this->includeFinancials = $includeFinancials;
    }

    /**
     * @return array<int, string>
     */
    protected function columns(): array
    {
        $base = [
            'Tip',
            'Šifra ugovaranja',
            'Grupa / Vrsta / Pozicija radova',
            'Podizvođač / Kooperant',
            'Naziv dokumenta',
            'Datum dokumenta',
            'Početak',
            'Kraj',
            'Uslovi plaćanja',
            'Napomene',
            'Avans',
            'Avans %',
            'BZnR',
            'Otpad',
            'Bankarska garancija',
            'Menica',
            'Dobro izvršenje posla',
            'Garancija garantni rok',
            'Depozit',
        ];

        if ($this->includeFinancials) {
            $base[] = 'Vrednost';
            $base[] = 'Valuta';
        }

        return $base;
    }

    protected function columnLetter(int $index): string
    {
        $letter = '';
        $index++;

        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    protected function lastColumnLetter(): string
    {
        return $this->columnLetter(count($this->columns()) - 1);
    }

    public function drawings()
    {
        $path = $this->logo ?: public_path('images/SC_logo_dva_reda.jpg');
        if (!is_file($path)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setDescription('Logo');
        $drawing->setPath($path);
        $drawing->setHeight(40);
        $drawing->setCoordinates('A1');
        $drawing->setOffsetX(2);
        $drawing->setOffsetY(2);

        return $drawing;
    }

    public function styles(Worksheet $sheet)
    {
        $widths = [
            'A' => 10,
            'B' => 14,
            'C' => 36,
            'D' => 28,
            'E' => 30,
            'F' => 14,
            'G' => 12,
            'H' => 12,
            'I' => 28,
            'J' => 24,
            'K' => 8,
            'L' => 10,
            'M' => 8,
            'N' => 8,
            'O' => 12,
            'P' => 8,
            'Q' => 12,
            'R' => 12,
            'S' => 8,
        ];

        if ($this->includeFinancials) {
            $widths['T'] = 16;
            $widths['U'] = 10;
        }

        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = $this->lastColumnLetter();
                $columns = $this->columns();

                $sheet->mergeCells('A1:A3');
                $sheet->mergeCells('B1:' . $lastCol . '1');
                $sheet->mergeCells('B2:' . $lastCol . '2');
                $sheet->mergeCells('B3:' . $lastCol . '3');

                $sheet->setCellValue('B1', 'STRUCTURA CONCEPT d.o.o. Beograd – Generalni izvođač');
                $sheet->setCellValue('B2', 'AŽURIRANJE UGOVARANJA — UGOVORI I ANEKSI');
                $sheet->setCellValue('B3', 'PROJEKAT: ' . ($this->nazivProjekta ?: '—'));

                $sheet->getStyle('B1:' . $lastCol . '3')->getFont()->setBold(true);
                $sheet->getStyle('B1:' . $lastCol . '3')->getAlignment()->setHorizontal('center')->setVertical('center');

                foreach ($columns as $idx => $label) {
                    $sheet->setCellValue($this->columnLetter($idx) . '4', $label);
                }

                $headerRange = 'A4:' . $lastCol . '4';
                $sheet->getStyle($headerRange)->getFont()->setBold(true);
                $sheet->getStyle($headerRange)->getAlignment()->setWrapText(true);
                $sheet->getStyle($headerRange)->getAlignment()->setHorizontal('center')->setVertical('center');
                $sheet->getStyle($headerRange)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('9ACD32');

                $row = 5;
                foreach ($this->data as $item) {
                    foreach ($columns as $idx => $_) {
                        $sheet->setCellValue($this->columnLetter($idx) . $row, $item[$idx] ?? '');
                    }
                    $row++;
                }

                $lastRow = max(4, $row - 1);
                $sheet->getStyle('A4:' . $lastCol . $lastRow)
                    ->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN);

                $sheet->getStyle('C5:C' . $lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('I5:J' . $lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A5:A' . $lastRow)->getAlignment()->setHorizontal('center');
                $sheet->getStyle('F5:H' . $lastRow)->getAlignment()->setHorizontal('center');
                $sheet->getStyle('K5:S' . $lastRow)->getAlignment()->setHorizontal('center');

                if ($this->includeFinancials) {
                    $sheet->getStyle('T5:T' . $lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle('U5:U' . $lastRow)->getAlignment()->setHorizontal('center');
                }
            },
        ];
    }
}
