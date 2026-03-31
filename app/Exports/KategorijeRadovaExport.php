<?php

namespace App\Exports;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

class KategorijeRadovaExport implements FromCollection, WithHeadings, WithStyles, WithTitle, WithEvents
{
    public function collection()
    {
        $data = collect();

        // Dodaj grupe radova
        $grupe = GrupaRadova::orderBy('sifra')->get();
        foreach ($grupe as $grupa) {
            $data->push([
                'Tip' => 'GRUPA',
                'Šifra' => $grupa->sifra,
                'Naziv' => $grupa->naziv,
                'Opis' => $grupa->opis,
                'Nadređena šifra' => '',
            ]);
        }

        // Dodaj vrste radova
        $vrste = VrstaRadova::with('grupa')->orderBy('sifra')->get();
        foreach ($vrste as $vrsta) {
            $data->push([
                'Tip' => 'VRSTA',
                'Šifra' => $vrsta->sifra,
                'Naziv' => $vrsta->naziv,
                'Opis' => $vrsta->opis,
                'Nadređena šifra' => $vrsta->grupa->sifra ?? '',
            ]);
        }

        // Dodaj pozicije radova
        $pozicije = PozicijaRadova::with('vrsta')->orderBy('sifra')->get();
        foreach ($pozicije as $pozicija) {
            $data->push([
                'Tip' => 'POZICIJA',
                'Šifra' => $pozicija->sifra,
                'Naziv' => $pozicija->naziv,
                'Opis' => $pozicija->opis,
                'Nadređena šifra' => $pozicija->vrsta->sifra ?? '',
            ]);
        }

        // Dodaj podpozicije radova
        $podpozicije = PodpozicijaRadova::with('pozicija')->orderBy('sifra')->get();
        foreach ($podpozicije as $podpozicija) {
            $data->push([
                'Tip' => 'PODPOZICIJA',
                'Šifra' => $podpozicija->sifra,
                'Naziv' => $podpozicija->naziv,
                'Opis' => $podpozicija->opis,
                'Nadređena šifra' => $podpozicija->pozicija->sifra ?? '',
            ]);
        }

        return $data;
    }

    public function headings(): array
    {
        return [
            'Tip',
            'Šifra',
            'Naziv',
            'Opis',
            'Nadređena šifra',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'size' => 12],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'FFC000']
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }

    public function title(): string
    {
        return 'Kategorije Radova';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                
                // Add header rows for company info and date
                $sheet->insertNewRowBefore(1, 3);
                
                // StructaConcept header
                $sheet->setCellValue('A1', 'StructaConcept');
                $sheet->mergeCells('A1:E1');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '4472C4']
                    ],
                    'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
                ]);
                
                // Date
                $sheet->setCellValue('A2', 'Datum exporta: ' . date('d.m.Y H:i'));
                $sheet->mergeCells('A2:E2');
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 11],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                
                // Empty row
                $sheet->setCellValue('A3', '');
                
                // Auto-size columns
                foreach (range('A', 'E') as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
                
                // Set row heights
                $sheet->getRowDimension(1)->setRowHeight(25);
                $sheet->getRowDimension(2)->setRowHeight(20);
                $sheet->getRowDimension(4)->setRowHeight(20);
                
                // Add borders to all cells with data
                $lastRow = $sheet->getHighestRow();
                $sheet->getStyle('A4:E' . $lastRow)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);
            },
        ];
    }
}
