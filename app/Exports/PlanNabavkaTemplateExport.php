<?php
namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PlanNabavkaTemplateExport implements FromArray, WithHeadings
{
    public function array(): array
    {
        // no data rows, only headings
        return [];
    }

    public function headings(): array
    {
        return [
            'Pozicija predmera',
            'Grupa radova',
            'Pozicija',
            'jedinica mere',
            'količina',
            'Datum isporuke',
            'Datum ugovaranja',
            'Status',
            'Napomena',
        ];
    }
}
