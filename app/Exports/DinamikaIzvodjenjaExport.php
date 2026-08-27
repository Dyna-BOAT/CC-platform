<?php

namespace App\Exports;

use App\Models\DinamikaIzvodjenja;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DinamikaIzvodjenjaExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected $projectId;
    protected $verzija;

    public function __construct($projectId, $verzija)
    {
        $this->projectId = $projectId;
        $this->verzija = $verzija;
    }

    public function collection()
    {
        return DinamikaIzvodjenja::with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'podpozicijaRadova',
                'user'
            ])
            ->where('project_id', $this->projectId)
            ->where('verzija_br', $this->verzija)
            ->orderBy('grupa_radova_id')
            ->orderBy('vrsta_radova_id')
            ->orderBy('pozicija_radova_id')
            ->get();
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
            'datum_pocetka_radova',
            'datum_kraja_radova',
            'cena',
            'napomene',
            'lokacija_na_objektu_opis',
            'lokacija_na_objektu_slika',
            'lokacija_pin_x',
            'lokacija_pin_y'
        ];
    }

    public function map($dinamika): array
    {
        return [
            $dinamika->msp_id ?? '',
            // sifra_ugovaranja
            $dinamika->sifra_ugovaranja,
            // wbs_kod
            $dinamika->wbs_kod ?? '',
            // sifra
            $dinamika->sifra ?? '',
            // pozicija_predmera (POZ. iz predmera)
            $dinamika->pozicija_predmera ?? '',
            // opis_aktivnosti
            $dinamika->opis_radova,
            $dinamika->kolicina ?? '',
            $dinamika->jedinica_mere ?? '',
            $dinamika->trajanje ?? '',
            $dinamika->pocetak_ir ? \Carbon\Carbon::parse($dinamika->pocetak_ir)->format('Y-m-d') : '',
            $dinamika->kraj_ir ? \Carbon\Carbon::parse($dinamika->kraj_ir)->format('Y-m-d') : '',
            $dinamika->prethodnici ?? '',
            $dinamika->naslednici ?? '',
            $dinamika->potpisivanje_ugovora ? \Carbon\Carbon::parse($dinamika->potpisivanje_ugovora)->format('Y-m-d') : '',
            $this->formatMsProjectDate($dinamika->realni_pocetak),
            $this->formatMsProjectDate($dinamika->realni_kraj),
            $dinamika->planirana_vrednost_radova !== null ? number_format($dinamika->planirana_vrednost_radova, 2, '.', '') : '',
            $dinamika->napomene,
            $dinamika->lokacija_na_objektu_opis,
            $dinamika->lokacija_na_objektu_slika,
            $dinamika->lokacija_pin_x !== null ? number_format($dinamika->lokacija_pin_x, 4, '.', '') : '',
            $dinamika->lokacija_pin_y !== null ? number_format($dinamika->lokacija_pin_y, 4, '.', '') : '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2EFDA']
            ]],
        ];
    }

    public function title(): string
    {
        return "Verzija {$this->verzija}";
    }

    /**
     * MS Project Start/Finish pri importu: "Fri 11/6/26" (dan, mesec/dan/godina).
     */
    private function formatMsProjectDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return \Carbon\Carbon::parse($value)->format('D n/j/y');
    }
}
