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
            'Šifra ugovaranja',
            'Grupa radova',
            'Vrsta radova',
            'Pozicija radova',
            'Podpozicija radova',
            'Opis radova',
            'Napomene',
            'Početak IR',
            'Kraj IR',
            'Realni početak',
            'Realni kraj',
            'Status aktivnosti',
            'Planirana vrednost radova',
            'Uneo',
            'Datum unosa'
        ];
    }

    public function map($dinamika): array
    {
        return [
            $dinamika->sifra_ugovaranja,
            $dinamika->grupaRadova ? $dinamika->grupaRadova->sifra . ' - ' . $dinamika->grupaRadova->naziv : '',
            $dinamika->vrstaRadova ? $dinamika->vrstaRadova->sifra . ' - ' . $dinamika->vrstaRadova->naziv : '',
            $dinamika->pozicijaRadova ? $dinamika->pozicijaRadova->sifra . ' - ' . $dinamika->pozicijaRadova->naziv : '',
            $dinamika->podpozicijaRadova ? $dinamika->podpozicijaRadova->naziv : '',
            $dinamika->opis_radova,
            $dinamika->napomene,
            $dinamika->pocetak_ir ? \Carbon\Carbon::parse($dinamika->pocetak_ir)->format('d.m.Y') : '',
            $dinamika->kraj_ir ? \Carbon\Carbon::parse($dinamika->kraj_ir)->format('d.m.Y') : '',
            $dinamika->realni_pocetak ? \Carbon\Carbon::parse($dinamika->realni_pocetak)->format('d.m.Y') : '',
            $dinamika->realni_kraj ? \Carbon\Carbon::parse($dinamika->realni_kraj)->format('d.m.Y') : '',
            $dinamika->status_aktivnosti,
            $dinamika->planirana_vrednost_radova ? number_format($dinamika->planirana_vrednost_radova, 2, ',', '.') : '',
            $dinamika->user ? $dinamika->user->name : '',
            $dinamika->created_at->format('d.m.Y H:i')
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
}
