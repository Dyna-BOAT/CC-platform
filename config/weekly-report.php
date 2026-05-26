<?php

return [
    /*
    | Referentni obrazac DI.OB.49 — Prilog 08 (iz repo šablona za izvođenje).
    | Generisani DOCX koristi PhpWord; ovaj fajl služi kao izvor za usklađivanje layouta.
    */
    'template_docx' => public_path('sabloniIzvodjenje/izvestaji/Prilog 08 _DI.OB.49 Nedeljni izvestaj.docx'),

    'drive_archive_path' => '4.0 Izvođenje/4.08 Izveštavanje/4.08.02 Nedeljni izveštaji',

    'general_contractor' => 'STRUCTURA CONCEPT d.o.o. Beograd',

    'form_oznaka' => 'DI.OB.49',
    'form_verzija' => 'A01',
    'predmet_izvestaja' => 'Uvid u tok izvođenja radova',
    'izvestaj_pripremio' => 'SC Tim gradilišta',
    'logo_path' => 'images/SC_logo_dva_reda.jpg',

    /** Dodatak uz ugovorni rok u zaglavlju (prazno = bez teksta). */
    'ugovor_rok_extension_note' => '',
];
