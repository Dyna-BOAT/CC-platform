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
                1,                             // id (MS Project task ID)
                '1.1.0.',                      // sifra_ugovaranja
                '1.1',                         // wbs_kod
                '1.1.0.',                      // sifra
                '1',                           // pozicija_predmera (POZ. iz predmera)
                'Geodetski radovi',            // opis_aktivnosti
                '',                             // kolicina
                '',                             // jedinica_mere
                '7 days',                      // trajanje
                '1.5.2026',                    // planirani_pocetak
                '7.5.2026',                    // planirani_kraj
                '',                            // prethodnici
                '2SS+10 days',                 // naslednici
                '15.4.2026',                   // datum_ugovaranja
                '2.5.2026',                    // datum_pocetka_radova
                '6.5.2026',                    // datum_kraja_radova
                50000.00,                      // cena
                '',                            // napomene
                'Ulaz A, etaža 2',             // lokacija_na_objektu_opis
                'https://example.com/plan-a',  // lokacija_na_objektu_slika
                34.1250,                       // lokacija_pin_x
                57.7800                        // lokacija_pin_y
            ],
            [
                2,
                '',
                '1.1',
                '1.1.1.',
                '1.1',
                'Snimanje građevinskih osa',
                '',                             // kolicina
                '',                             // jedinica_mere
                '3 days',                      // trajanje
                '2.5.2026',
                '4.5.2026',
                '1SS+10 days',                 // prethodnici
                '3FS',                         // naslednici
                '',
                '2.5.2026',
                '4.5.2026',
                25000.00,
                'Rano ujutro',
                '',
                '',
                '',
                ''
            ],
            [
                3,
                '',
                '1.2',
                '1.1.2.',
                '1.2',
                'Elaborat',
                '',                             // kolicina
                '',                             // jedinica_mere
                '4 days',                      // trajanje
                '3.5.2026',
                '6.5.2026',
                '2FS',                         // prethodnici
                '',                            // naslednici
                '',
                '3.5.2026',
                '6.5.2026',
                25000.00,
                '',
                '',
                '',
                '',
                ''
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'id',
            'sifra_ugovaranja',
            'wbs_kod',
            'sifra',
            'pozicija_predmera',
            'opis_aktivnosti',
            'kolicina',
            'jedinica_mere',
            'trajanje',
            'planirani_pocetak',
            'planirani_kraj',
            'prethodnici',
            'naslednici',
            'datum_ugovaranja',
            'realni_pocetak',
            'realni_kraj',
            'cena',
            'napomene',
            'lokacija_na_objektu_opis',
            'lokacija_na_objektu_slika',
            'lokacija_pin_x',
            'lokacija_pin_y'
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
            'A' => 10,  // id (MS Project)
            'B' => 20,  // sifra_ugovaranja
            'C' => 14,  // wbs_kod
            'D' => 15,  // sifra
            'E' => 14,  // pozicija_predmera
            'F' => 35,  // opis_aktivnosti
            'G' => 15,  // kolicina
            'H' => 10,  // jedinica_mere
            'I' => 12,  // trajanje
            'J' => 15,  // planirani_pocetak
            'K' => 12,  // planirani_kraj
            'L' => 28,  // prethodnici
            'M' => 28,  // naslednici
            'N' => 15,  // datum_ugovaranja
            'O' => 15,  // realni_pocetak
            'P' => 15,  // realni_kraj
            'Q' => 15,  // cena
            'R' => 35,  // napomene
            'S' => 35,  // lokacija_na_objektu_opis
            'T' => 40,  // lokacija_na_objektu_slika
            'U' => 14,  // lokacija_pin_x
            'V' => 14,  // lokacija_pin_y
        ];
    }
}
