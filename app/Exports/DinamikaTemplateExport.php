<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class DinamikaTemplateExport implements FromArray, WithHeadings, WithStyles, WithColumnWidths
{
    public function array(): array
    {
        // Primer podataka - korisnik može obrisati ove redove ili dodati svoje
        return [
            [
                'PU-001',           // sifra_ugovaranja
                'D-001',            // sifra
                'Priprema terena',  // activity
                '1.2.2026',         // start
                '15.2.2026',        // finish
                '10.1.2026',        // contract
                14,                 // duration
                150000.00,          // cost
                'Primer aktivnosti' // napomene
            ],
            [
                'PU-001',
                'D-002',
                'Iskop temelja',
                '16.2.2026',
                '28.2.2026',
                '10.1.2026',
                12,
                250000.00,
                ''
            ],
            [
                'PU-002',
                'D-003',
                'Betonski radovi',
                '1.3.2026',
                '20.3.2026',
                '15.1.2026',
                19,
                500000.00,
                'Potreban kvalitetan beton'
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'sifra_ugovaranja',
            'sifra',
            'activity',
            'start',
            'finish',
            'contract',
            'duration',
            'cost',
            'napomene'
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Stilizacija zaglavlja
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 12,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 20,  // sifra_ugovaranja
            'B' => 15,  // sifra
            'C' => 35,  // activity
            'D' => 15,  // start
            'E' => 15,  // finish
            'F' => 15,  // contract
            'G' => 12,  // duration
            'H' => 15,  // cost
            'I' => 30,  // napomene
        ];
    }
}
