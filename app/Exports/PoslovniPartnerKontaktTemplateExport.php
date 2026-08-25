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
                'ACME d.o.o.',
                'dobavljac',
                'office@acme.rs',
                '123456789',
                '01234567',
                'Beograd',
                'Srbija',
                'gradjevinski_materijal_i_elementi|sistemi_oprema_i_uredjaji',
                'elektro_materijal|boje_lakovi_premazi',
                'Trgovina građevinskim materijalom',
                'aktivan',
                '',
                '',
                '',
                '',
                '',
                '',
                'Petar Petrović',
                '',
                'petar@acme.rs',
                '+381 64 123 456',
                'Nabavka',
            ],
            [
                'ACME d.o.o.',
                'dobavljac',
                'office@acme.rs',
                '123456789',
                '01234567',
                'Beograd',
                'Srbija',
                'gradjevinski_materijal_i_elementi|sistemi_oprema_i_uredjaji',
                'elektro_materijal|boje_lakovi_premazi',
                'Trgovina građevinskim materijalom',
                'aktivan',
                '',
                '',
                '',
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
            'partner_tip_partnera',
            'partner_delatnost',
            'partner_primarna_delatnost',
            'partner_status',
            'partner_status_komentar',
            'partner_prihod_2025',
            'partner_broj_zaposlenih',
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
