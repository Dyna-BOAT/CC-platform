<?php

namespace App\Exports;

use App\Services\CompanyBrandService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PlanPodugovaranjaExport implements WithDrawings, WithStyles, WithEvents
{
    use Exportable;

    /** @var array<int, array<int, mixed>> */
    protected array $data;

    protected string $nazivProjekta;

    protected ?string $logo;

    protected bool $includeFinancials;

    protected string $documentTitle;

    /**
     * @param array<int, array<int, mixed>> $data
     */
    public function __construct(
        array $data,
        string $nazivProjekta,
        ?string $logo = null,
        bool $includeFinancials = false,
        string $documentTitle = 'LISTA PODIZVOĐAČA — UGOVORENI KOOPERANTI',
    ) {
        $this->data = $data;
        $this->nazivProjekta = $nazivProjekta;
        $this->logo = $logo;
        $this->includeFinancials = $includeFinancials;
        $this->documentTitle = $documentTitle;
    }

    /**
     * Redosled kolona u zavisnosti od toga da li su finansije uključene.
     *
     * @return array<int, string>
     */
    protected function columns(): array
    {
        if ($this->includeFinancials) {
            return [
                'Šifra ugovaranja',
                'Grupa / Vrsta / Pozicija radova',
                'Podizvođač / Kooperant',
                'Vrednost ugovora',
                'Valuta',
                'Datum ugovora',
                'Početak IR',
                'Kraj IR',
                'Rok odobrenja podizvođača',
            ];
        }

        return [
            'Šifra ugovaranja',
            'Grupa / Vrsta / Pozicija radova',
            'Podizvođač / Kooperant',
            'Datum ugovora',
            'Početak IR',
            'Kraj IR',
            'Rok odobrenja podizvođača',
        ];
    }

    protected function lastColumnLetter(): string
    {
        // Header je uvek od A; broj kolona = count(columns)
        $count = count($this->columns());
        return chr(ord('A') + $count - 1);
    }

    public function drawings()
    {
        $path = is_string($this->logo) && is_file($this->logo)
            ? $this->logo
            : app(CompanyBrandService::class)->logoAbsolutePath();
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
        $widths = $this->includeFinancials
            ? ['A' => 14, 'B' => 40, 'C' => 30, 'D' => 18, 'E' => 10, 'F' => 14, 'G' => 14, 'H' => 14, 'I' => 18]
            : ['A' => 14, 'B' => 40, 'C' => 30, 'D' => 14, 'E' => 14, 'F' => 14, 'G' => 18];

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

                $sheet->mergeCells('A1:A3');
                $sheet->mergeCells('B1:' . $lastCol . '1');
                $sheet->mergeCells('B2:' . $lastCol . '2');
                $sheet->mergeCells('B3:' . $lastCol . '3');

                $sheet->setCellValue('B1', app(CompanyBrandService::class)->displayName());
                $sheet->setCellValue('B2', $this->documentTitle);
                $sheet->setCellValue('B3', 'PROJEKAT: ' . ($this->nazivProjekta ?: '—'));

                $sheet->getStyle('B1:' . $lastCol . '3')->getFont()->setBold(true);
                $sheet->getStyle('B1:' . $lastCol . '3')->getAlignment()->setHorizontal('center')->setVertical('center');

                $columns = $this->columns();
                foreach ($columns as $idx => $label) {
                    $cell = chr(ord('A') + $idx) . '4';
                    $sheet->setCellValue($cell, $label);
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
                        $cell = chr(ord('A') + $idx) . $row;
                        $sheet->setCellValue($cell, $item[$idx] ?? '');
                    }
                    $row++;
                }

                $lastRow = max(4, $row - 1);
                $sheet->getStyle('A4:' . $lastCol . $lastRow)
                    ->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN);

                $sheet->getStyle('B5:B' . $lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A5:A' . $lastRow)->getAlignment()->setHorizontal('center');

                if ($this->includeFinancials) {
                    $sheet->getStyle('D5:D' . $lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle('E5:' . $lastCol . $lastRow)->getAlignment()->setHorizontal('center');
                } else {
                    $sheet->getStyle('D5:' . $lastCol . $lastRow)->getAlignment()->setHorizontal('center');
                }
            },
        ];
    }
}
