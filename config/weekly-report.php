<?php

return [
    /*
    | Referentni obrazac DI.OB.49 — Prilog 08 (iz repo šablona za izvođenje).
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

    'percent_section_title' => 'PROCENTUALNA IZVEDENOST RADOVA ( po nedeljama  po operacijama )',
    'percent_section_intro' => 'U nastavku je data procentualna izvedenost radova zaključno sa datumom izrade izveštaja, kao i planirana procentualna izvedenost radova u narednih 30 dana:',
    'prilog_1_title' => 'Prilog 1. Tabela procentualne izvedenosti radova',

    'dinamika_section_title' => 'DINAMIKA RADOVA',

    'prilog_2_registri' => [
        'Prilog 2. -Registar podneska materijala-AG radovi',
        'Prilog 2. -Registar podneska materijala-TS instalacije',
        'Prilog 2. -Registar podneska materijala-EE instalacije',
        'Prilog 2. -Registar podneska materijala-TT instalacije',
        'Prilog 2. -Registar podneska materijala-VIK instalacije',
    ],

    /**
     * Tekstualna polja izveštaja (ključ => meta).
     * legacy — kolona u project_weekly_reports za starije snimke.
     */
    'section_fields' => [
        'mikro_dinamika' => [
            'label' => 'Mikro dinamika:',
            'group' => 'dinamika',
            'legacy' => 'rezime_nedelje',
            'rows' => 4,
        ],
        'ag_radovi' => [
            'label' => 'AG radovi:',
            'group' => 'dinamika',
            'rows' => 12,
        ],
        'tt_vik_instalacije' => [
            'label' => 'TT i VIK instalacije:',
            'group' => 'dinamika',
            'rows' => 8,
        ],
        'ee_instalacije' => [
            'label' => 'EE instalacije:',
            'group' => 'dinamika',
            'rows' => 8,
        ],
        'osnove_crteze' => [
            'label' => 'OSNOVA PODOVA / ZIDOVA / PLAFONA',
            'group' => 'osnove',
            'rows' => 4,
            'hint' => 'Opis ili napomena uz priloge crteža (slike se dodaju ručno u Word).',
        ],
        'radovi_naredne_dve_nedelje' => [
            'label' => 'RADOVI U NAREDNE DVE NEDELJE:',
            'group' => 'plan',
            'legacy' => 'plan_naredne_nedelje',
            'rows' => 10,
        ],
        'radovi_kriticni_put' => [
            'label' => 'RADOVI NA KRITIČNOM PUTU:',
            'group' => 'rizici',
            'rows' => 6,
        ],
        'kasnjenja' => [
            'label' => 'OPISNO EVENTUALNA KAŠNJENJA U IZVOĐENJU RADOVA:',
            'group' => 'rizici',
            'legacy' => 'odstupanja',
            'rows' => 4,
        ],
        'status_nabavke' => [
            'label' => 'STATUS NABAVKE MATERIJALA',
            'group' => 'nabavka',
            'rows' => 3,
            'hint' => 'Prazno = u DOCX se ispisuju naslovi Prilog 2 registara.',
        ],
        'projektna_dokumentacija' => [
            'label' => 'PROJEKTNA DOKUMENTACIJA',
            'group' => 'ostalo',
            'rows' => 3,
        ],
        'dodatne_ponude' => [
            'label' => 'DODATNE PONUDE',
            'group' => 'ostalo',
            'rows' => 12,
        ],
        'fotodokumentacija' => [
            'label' => 'FOTODOKUMENTACIJA',
            'group' => 'ostalo',
            'rows' => 6,
            'hint' => 'Numerisane stavke (npr. 1.Fasada … 2.Fasada …).',
        ],
        'vreme_uslovi' => [
            'label' => 'Vremenske prilike / uslovi (interno, ne u glavni obrazac)',
            'group' => 'interno',
            'legacy' => 'vreme_uslovi',
            'rows' => 2,
            'docx' => false,
        ],
        'bznr_kvalitet' => [
            'label' => 'BZnR i kvalitet (interno)',
            'group' => 'interno',
            'legacy' => 'bznr_kvalitet',
            'rows' => 2,
            'docx' => false,
        ],
    ],

    'section_groups' => [
        'dinamika' => 'Dinamika radova',
        'osnove' => 'Osnove',
        'plan' => 'Plan',
        'rizici' => 'Rizici i kašnjenja',
        'nabavka' => 'Nabavka',
        'ostalo' => 'Ostalo',
        'interno' => 'Interne beleške (ne ulaze u DOCX)',
    ],
];
