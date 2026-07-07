<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PoslovniPartnerKontaktTemplateExport implements FromArray, WithHeadings
{
    public function array(): array
    {
        return [
            [
                'ACME d.o.o.',          // partner_naziv
                'dobavljac',            // partner_tip (investitor|podizvodjac|dobavljac|projektant)
                'office@acme.rs',       // partner_email
                '123456789',            // partner_pib
                '01234567',             // partner_identifikacioni_broj
                'Beograd',              // partner_mesto
                'Srbija',               // partner_drzava
                '',                     // partner_subcategory_id (opciono)
                '',                     // partner_broj_dana_placanja (opciono)
                '',                     // partner_datum_placanja (YYYY-MM-DD) (opciono)
                'Petar Petrović',       // kontakt_ime (ime i prezime u jednom polju)
                '',                     // kontakt_prezime (zastarelo — spaja se u kontakt_ime)
                'petar@acme.rs',        // kontakt_email (opciono)
                '+381 64 123 456',      // kontakt_telefon (opciono)
                'Nabavka',              // kontakt_pozicija (opciono)
            ],
            [
                'ACME d.o.o.',
                'dobavljac',
                'office@acme.rs',
                '123456789',
                '01234567',
                'Beograd',
                'Srbija',
                '',
                '',
                '',
                'Jelena Jovanović',
                '',
                'jelena@acme.rs',
                '+381 11 555 555',
                'Komercijala',
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'partner_naziv',
            'partner_tip',
            'partner_email',
            'partner_pib',
            'partner_identifikacioni_broj',
            'partner_mesto',
            'partner_drzava',
            'partner_subcategory_id',
            'partner_broj_dana_placanja',
            'partner_datum_placanja',
            'kontakt_ime',
            'kontakt_prezime',
            'kontakt_email',
            'kontakt_telefon',
            'kontakt_pozicija',
        ];
    }
}

