<?php

namespace App\Exports;

use App\Services\CompanyBrandService;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AzuriranjeUgovaranjaExport implements WithDrawings, WithStyles, WithEvents, WithTitle
{
    use Exportable;

    /** @var array<int, array<int, mixed>> */
    protected array $data;

    protected string $nazivProjekta;

    protected ?string $logo;

    protected bool $includeFinancials;

    protected ?string $sheetTitle;

    /**
     * @param array<int, array<int, mixed>> $data
     */
    public function __construct(
        array $data,
        string $nazivProjekta,
        ?string $logo = null,
        bool $includeFinancials = false,
        ?string $sheetTitle = null,
    ) {
        $this->data = $data;
        $this->nazivProjekta = $nazivProjekta;
        $this->logo = $logo;
        $this->includeFinancials = $includeFinancials;
        $this->sheetTitle = $sheetTitle;
    }

    /**
     * @return array<int, string>
     */
    protected function columns(): array
    {
        $base = [
            'Tip',
            'Grupa / Vrsta / Pozicija radova',
            'Podizvođač / Kooperant',
            'Naziv dokumenta',
            'Datum dokumenta',
            'Uslovi plaćanja',
            'Napomene',
            'Prilozi',
            'Sredstva obezbeđenja',
        ];

        if ($this->includeFinancials) {
            $base[] = 'Troškovi gradilišta';
            $base[] = 'Vrednost ugovora';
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

    public function title(): string
    {
        $title = trim((string) ($this->sheetTitle ?: $this->nazivProjekta ?: 'Projekat'));
        $title = preg_replace('/[\[\]\*\:\/\\\\\?]/', ' ', $title) ?? 'Projekat';
        $title = trim(preg_replace('/\s+/', ' ', $title) ?? 'Projekat');

        if ($title === '') {
            $title = 'Projekat';
        }

        return mb_substr($title, 0, 31);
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
        $widths = [
            'A' => 10,
            'B' => 36,
            'C' => 28,
            'D' => 30,
            'E' => 14,
            'F' => 28,
            'G' => 24,
            'H' => 18,
            'I' => 26,
        ];

        if ($this->includeFinancials) {
            $widths['J'] = 18;
            $widths['K'] = 18;
            $widths['L'] = 10;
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

                $sheet->setCellValue('B1', app(CompanyBrandService::class)->displayName());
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

                $sheet->setAutoFilter('A4:' . $lastCol . '4');

                $sheet->getStyle('B5:D' . $lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('F5:I' . $lastRow)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A5:A' . $lastRow)->getAlignment()->setHorizontal('center');
                $sheet->getStyle('E5:E' . $lastRow)->getAlignment()->setHorizontal('center');

                if ($this->includeFinancials) {
                    $sheet->getStyle('J5:K' . $lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle('J5:L' . $lastRow)->getAlignment()->setHorizontal('center');
                }
            },
        ];
    }
}
