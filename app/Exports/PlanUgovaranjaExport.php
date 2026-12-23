<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithEvents;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use App\Services\CompanyBrandService;
use Maatwebsite\Excel\Concerns\Exportable;


class PlanUgovaranjaExport implements WithDrawings, WithStyles, WithEvents
{
    use Exportable;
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

    // public function array(): array
    // {
    //     return $this->data;
    // }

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
        $path = $this->documentLogoPath();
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
        $sheet->getColumnDimension('A')->setWidth(35);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(35);
        $sheet->getColumnDimension('D')->setWidth(15);
        $sheet->getColumnDimension('E')->setWidth(15);
        $sheet->getColumnDimension('F')->setWidth(15);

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
                $sheet->setCellValue('A4', 'Grupa Radova');
                $sheet->setCellValue('B4', 'Status ugovaranja');
                $sheet->setCellValue('C4', 'Naziv kooperanta');
                $sheet->setCellValue('D4', 'Potpisivanje ugovora');
                $sheet->setCellValue('E4', 'Početak izvođenja radova');
                $sheet->setCellValue('F4', 'Krajnji datum za odobrenje podizvođača');

                $sheet->getStyle('A4:F4')->getAlignment()->setWrapText(true);
                $sheet->getStyle('A4:F4')->getFont()->setBold(true);
                $sheet->getStyle('A4:F4')->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('9ACD32');
                $sheet->getStyle('A4:F4')->getAlignment()->setHorizontal('center')->setVertical('center');

                // Upis podataka od reda 5
                $row = 5;
                foreach ($this->data as $item) {
                    $sheet->setCellValue('A' . $row, $item[0]);
                    $sheet->setCellValue('B' . $row, $item[1]);
                    $sheet->setCellValue('C' . $row, $item[2]);
                    $sheet->setCellValue('D' . $row, $item[3]);
                    $sheet->setCellValue('E' . $row, $item[4]);
                    $sheet->setCellValue('F' . $row, $item[5]);
                    // $sheet->setCellValue('G' . $row, $item[6]);
                    $row++;
                }

                // Border za subheading + podatke
                $sheet->getStyle('A4:G4' . ($row - 1))
                    ->getBorders()->getAllBorders()
                    ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            }
        ];
    }

    private function documentLogoPath(): string
    {
        if (is_string($this->logo) && is_file($this->logo)) {
            return $this->logo;
        }

        return app(CompanyBrandService::class)->logoAbsolutePath();
    }
}
