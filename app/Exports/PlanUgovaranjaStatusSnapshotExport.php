<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Maatwebsite\Excel\Concerns\Exportable;

class PlanUgovaranjaStatusSnapshotExport implements FromArray, WithHeadings, WithStyles
{
    use Exportable;
    protected $data;
    protected $projectName;
    protected $date;

    public function __construct($data, $projectName, $date)
    {
        $this->data = $data;
        $this->projectName = $projectName;
        $this->date = $date;
    }

    public function array(): array
    {
        return $this->data;
    }

    public function headings(): array
    {
        return [
            'Šifra ugovaranja',
            'Šifra',
            'Opis aktivnosti',
            'Planirani početak',
            'Planirani kraj',
            'Datum ugovaranja',
            'Datum početka radova',
            'Datum kraja radova',
            'Cena',
            'Napomene',
            'Status ugovaranja',
            'Kooperant',
            'Datum preseka',
            'Projekat'
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1:O1')->getFont()->setBold(true);
        $sheet->getStyle('A1:O1')->getAlignment()->setHorizontal('center');
        return [];
    }
}
