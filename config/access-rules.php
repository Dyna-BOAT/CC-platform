<?php

/**
 * Pravila pristupa folderima po ulogama
 * 
 * Struktura:
 * 'Naziv_Pravila' => [
 *     'roles' => ['uloga1', 'uloga2*'], // * = prefix match (npr. 'Rukovodilac*')
 *     'folders' => ['folder1', 'folder2', ...]
 * ]
 * 
 * Primeri:
 * - 'Rukovodilac*' → sve uloge koje počinju sa 'Rukovodilac'
 * - 'Koordinator projekta' → egzaktno poklapanje
 */

return [
    'access_rules' => [
        'Rukovodioci' => [
            'roles' => ['Rukovodilac radova na gradilištu AG'], // * znači prefix match
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                // '1.0 Administracija/1.03 Ugovori/Podizvođači',
                // '1.0 Administracija/1.03 Ugovori/Dobavljači',
                '1.05 Primopredaja',
                '1.06 Dozvole',
                '1.06 QMS',
                '1.11 Otpremnice materijala',
                '1.12 Računi',
                '2.0 Komunikacija',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '4.01 OLGK kooperanata',
                '4.02 Računi kooperanata',
                '4.03 Situacije kooperanata',
                '4.04 Upravljanje otpadom',
                '4.05 Upravljanje kvalitetom',
                '4.05.01 Ček liste',
                '4.05.01 NCR',
                '4.06 Nabavka',
                '4.07 Dinamički planovi',
                '4.08 Izveštavanje',
                '4.08.01 Dnevni izveštaji',
                '4.08.02 Nedeljni izveštaji',
                '4.09 Fotodokumentacija',
                '5.0 BZnR',
                '6.0 Tehnički prijem',
                '7.0 Primopredaja radova',
                '7.01 Zapisnici o kontroli izvedenih radova',
                '7.02 Liste primedbi (Snag)',
                '7.03 Zapisnici o otklanjanju nedostataka',
            ]
        ],
        'Pravnik' => [
            'roles' => ['Pravnik'], // * znači prefix match
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                '1.03 Ugovori',
                'Podizvođači',
                'Dobavljači',
                '1.05 Primopredaja',
                '1.06 Dozvole',
                '1.06 QMS',
                '1.11 Otpremnice materijala',
                '1.12 Računi',
                '2.0 Komunikacija',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '4.01 OLGK kooperanata',
                '4.02 Računi kooperanata',
                '4.03 Situacije kooperanata',
                '7.0 Primopredaja radova',
                '7.01 Zapisnici o kontroli izvedenih radova',
                '7.02 Liste primedbi (Snag)',
                '7.03 Zapisnici o otklanjanju nedostataka',
            ]
        ],
        'Koordinatori' => [
            'roles' => ['Koordinator projekta', 'admin', 'Menadžer gradilišne dokumentacije'],
            'folders' => [
                '1.0 Administracija',
                '2.0 Komunikacija',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '5.0 BZnR',
                '6.0 Tehnički prijem',
                '7.0 Primopredaja radova',
                '8.0 Razno'
            ]
        ],
        'Direktori' => [
            'roles' => ['direktor', 'Direktor', 'izvrsni direktor', 'Izvršni direktor', 'tehnicki direktor', 'Tehnički direktor'],
            'folders' => [
                '1.0 Administracija',
                '2.0 Komunikacija',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '5.0 BZnR',
                '6.0 Tehnički prijem',
                '7.0 Primopredaja radova'
            ]
        ],
        'Tehnička priprema' => [
            'roles' => ['projektant', 'Projektant', 'inženjer', 'Inženjer', 'tehnicki*', 'Tehnički*'],
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                '1.03 Ugovori',
                'Podizvođači',
                'Dobavljači',
                'Saradnici',
                '1.10 Ponude',
                '2.0 Komunikacija',
                '2.01 IZLAZ',
                '2.01.02 Podnesci materijala ( MS )',
                '2.01.03 Metodologija radova( MTS )',
                '2.01.04 Upit za informaciju( RFI )',
                '2.01.05 Zahtev za izmenu( RFC )',
                '2.02 ULAZ',
                '2.02.04 Nalozi',
                '3.0 Projektovanje',
            ]
        ],
        'Dokument menadžeri' => [
            'roles' => ['Menadžer gradilišne dokumentacije'],
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                '1.03 Ugovori',
                'Podizvođači',
                'Dobavljači',
                'Investitor',
                '1.04 Ugovori',
                '1.05 Primopredaja',
                '1.06 Dozvole',
                '1.06 QMS',
                '1.11 Otpremnice materijala',
                '1.12 Računi',
                '2.0 Komunikacija',
                '2.01 IZLAZ',
                '2.01.01 Obaveštenja',
                '2.01.02 Podnesci materijala ( MS )',
                '2.01.03 Metodologija radova ( MTS )',
                '2.01.04 Upit za informaciju ( RFI )',
                '2.01.05 Zahtev za izmenu ( RFC )',
                '2.01.06 Transmitali ( TRM )',
                '2.01.07 Dopisi',
                '2.02 IZLAZ',
                '2.02.01 Obaveštenja',
                '2.02.02 Odgovori',
                '2.02.03 Dopisi',
                '2.02.04 Nalozi',
                '2.03 Protokoli sa sastanaka ( MoM )',
                '2.04 Matrica komunikacije',
                '2.05 Organigram',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '4.01 OLGK kooperanata',
                '4.02 Računi kooperanata',
                '4.03 Situacije kooperanata',
                '7.0 Primopredaja radova',
                '7.01 Zapisnici o kontroli izvedenih radova',
                '7.02 Liste primedbi (Snag)',
                '7.03 Zapisnici o otklanjanju nedostataka',
                '5.0 BZnR',
                '6.0 Tehnički prijem',
                '7.0 Primopredaja radova',
                '8.0 Razno'
            ]
        ],
        'Rukovodilac sektora' => [
            'roles' => ['Rukovodilac sektora za MEP'],
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                '1.03 Ugovori',
                'Podizvođači',
                'Dobavljači',
                'Investitor',
                '1.04 Ugovori',
                '1.05 Primopredaja',
                '1.06 Dozvole',
                '1.06 QMS',
                '1.11 Otpremnice materijala',
                '1.12 Računi',
                '2.0 Komunikacija',
                '2.01 IZLAZ',
                '2.01.01 Obaveštenja',
                '2.01.02 Podnesci materijala ( MS )',
                '2.01.03 Metodologija radova ( MTS )',
                '2.01.04 Upit za informaciju ( RFI )',
                '2.01.05 Zahtev za izmenu ( RFC )',
                '2.01.06 Transmitali ( TRM )',
                '2.01.07 Dopisi',
                '2.02 IZLAZ',
                '2.02.01 Obaveštenja',
                '2.02.02 Odgovori',
                '2.02.03 Dopisi',
                '2.02.04 Nalozi',
                '2.03 Protokoli sa sastanaka ( MoM )',
                '2.04 Matrica komunikacije',
                '2.05 Organigram',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '4.01 OLGK kooperanata',
                '4.02 Računi kooperanata',
                '4.03 Situacije kooperanata',
                '7.0 Primopredaja radova',
                '7.01 Zapisnici o kontroli izvedenih radova',
                '7.02 Liste primedbi (Snag)',
                '7.03 Zapisnici o otklanjanju nedostataka',
                '5.0 BZnR',
                '6.0 Tehnički prijem',
                '7.0 Primopredaja radova',
                '8.0 Razno'
            ]
        ],
        'Ostali' => [
            'roles' => ['Projektant*', 'Inženjer'],
            'folders' => [
                '1.0 Administracija',
                '1.01 Prijave',
                '1.02 Rešenja',
                '1.03 Imenovanja',
                '1.06 Dozvole',
                '1.07 QMS',
                '2.0 Komunikacija',
                '2.01 IZLAZ',
                '2.01.01 Obaveštenja',
                '2.01.02 Podnesci materijala ( MS )',
                '2.01.03 Metodologija radova ( MTS )',
                '2.01.04 Upit za informaciju ( RFI )',
                '2.01.06 Transmitali ( TRM )',
                '2.01.7 Tehnička dokumentacija ( TD )',
                '2.02 ULAZ',
                '2.02.01 Obaveštenja',
                '2.02.02 Odgovori',
                '2.02.03 Dopisi',
                '2.03 Protokoli sa sastanaka ( MoM )',
                '2.04 Matrica komunikacije',
                '2.05 Organigram',
                '3.0 Projektovanje',
                '4.0 Izvođenje',
                '4.05 Upravljanje kvalitetom',
                '4.06 Nabavka',
                '4.07 Dinamički planovi',
                '4.08 Izveštavanje',
                '4.08.01 Dnevni izveštaji',
                '4.08.02 Nedeljni izveštaji',
                '4.09 Fоtodokumentacija'
            ]
        ],
        // Dodajte nova pravila ovdje:
        // 'NovoNazivPravila' => [
        //     'roles' => ['Uloga1*', 'Uloga2'],
        //     'folders' => ['Folder1', 'Folder2']
        // ]
    ]
];
