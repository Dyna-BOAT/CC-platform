<?php

namespace App\Exports;

use App\Services\CompanyBrandService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IzabraniIzvodjaciExport implements FromArray, WithDrawings, WithStyles, WithEvents
{
    protected $data;
    protected $naziv_projekta;
    protected $tip_projekta;
    protected $logo;

    public function __construct($data, $naziv_projekta, $tip_projekta, $logo)
    {
        $this->data = $data;
        $this->naziv_projekta = $naziv_projekta;
        $this->tip_projekta = $tip_projekta;
        $this->logo = $logo;
    }

    public function array(): array
    {
        return $this->data;
    }

    // Podaci počinju od reda 5
    // public function startRow(): int
    // {
    //     return 5;
    // }

    public function drawings()
    {
        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setDescription('Logo');
        $path = is_string($this->logo) && is_file($this->logo)
            ? $this->logo
            : app(CompanyBrandService::class)->logoAbsolutePath();
        if (! is_file($path)) {
            return [];
        }

        $drawing->setPath($path);
        $drawing->setHeight(35);
        $drawing->setCoordinates('A1');
        $drawing->setOffsetX(1);
        $drawing->setOffsetY(1);

        return $drawing;
    }

    public function styles(Worksheet $sheet)
    {
        // Širine kolona
        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setWidth(45);
        $sheet->getColumnDimension('C')->setWidth(35);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            \Maatwebsite\Excel\Events\AfterSheet::class => function (\Maatwebsite\Excel\Events\AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                // Logo i header
                $sheet->mergeCells('A1:A3');
                $sheet->mergeCells('B1:C1');
                $sheet->mergeCells('B2:C2');
                $sheet->mergeCells('B3:C3');

                $sheet->setCellValue('B1', app(CompanyBrandService::class)->displayName());
                $sheet->setCellValue('B2', 'LISTA PODIZVOĐAČA');
                $sheet->setCellValue('B3', 'PROJEKAT: ' . ($this->naziv_projekta ?? 'Naziv projekta nije prosleđen'));

                // Stilizacija glavnog header-a
                $sheet->getStyle('B1:C3')->getFont()->setBold(true);
                $sheet->getStyle('B1:C3')->getAlignment()->setHorizontal('center')->setVertical('center');

                // Subheading red 4
                $sheet->setCellValue('A4', 'R.br.');
                $sheet->setCellValue('B4', 'OPIS (VRSTA RADOVA)');
                $sheet->setCellValue('C4', 'NAZIV FIRME');

                $sheet->getStyle('A4:C4')->getFont()->setBold(true);
                $sheet->getStyle('A4:C4')->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('9ACD32');
                $sheet->getStyle('A4:C4')->getAlignment()->setHorizontal('center')->setVertical('center');

                // Upis podataka od reda 5
                $row = 5;
                foreach ($this->data as $item) {
                    $sheet->setCellValue('A' . $row, $item[0]);
                    $sheet->setCellValue('B' . $row, $item[1]);
                    $sheet->setCellValue('C' . $row, $item[2]);
                    $row++;
                }

                // Border za subheading + podatke
                $sheet->getStyle('A4:C' . ($row - 1))
                    ->getBorders()->getAllBorders()
                    ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            }
        ];
    }
}
