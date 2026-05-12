<?php
namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PlanNabavkaTemplateExport implements FromArray, WithHeadings
{
    public function array(): array
    {
        // Samo headeri, bez podataka
        return [];
    }

    public function headings(): array
    {
        // Redosled i nazivi kolona u Excel šablonu za Plan nabavke.
        // Import normalizuje headere u snake_case ključeve (npr. "Br. predmera" -> "br_predmera").
        return [
            'Br. predmera',         // br_predmera          -> DB: pozicija_predmera
            'Grupa radova',         // grupa_radova         -> DB: grupa_radova
            'Pozicija / materijal', // pozicija_materijal   -> DB: pozicija (+ opis_materijala fallback)
            'Jedinica mere',        // jedinica_mere        -> DB: jedinica_mere
            'Količina',             // kolicina             -> DB: kolicina + proverene_kolicine
            'Datum isporuke',       // datum_isporuke       -> DB: datum_isporuke
            'Datum ugovaranja',     // datum_ugovaranja     -> DB: datum_ugovaranja
            'Status',               // status               -> DB: status
            'Napomena',             // napomena             -> DB: napomena
        ];
    }
}
