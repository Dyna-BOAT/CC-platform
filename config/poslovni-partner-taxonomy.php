<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tip partnera — poslovna taksonomija (kategorija delatnosti)
    |--------------------------------------------------------------------------
    */
    'tip_partnera' => [
        'gradjevinski_radovi' => 'Građevinski radovi',
        'gradjevinski_materijal_i_elementi' => 'Građevinski materijal i elementi',
        'sistemi_oprema_i_uredjaji' => 'Sistemi, oprema i uređaji',
        'projektovanje_i_usluge' => 'Projektovanje i usluge',
        'konstrukcije_i_strukturalni_elementi' => 'Konstrukcije i strukturalni elementi',
        'investitorska_kompanija' => 'Investitorska kompanija',
        'ostalo' => 'Ostalo',
    ],

    /*
    |--------------------------------------------------------------------------
    | Delatnost — podrazumevani tip_partnera po stavci (može se ručno promeniti)
    |--------------------------------------------------------------------------
    */
    'delatnosti' => [
        'elektro_infrastruktura' => [
            'label' => 'Elektro infrastruktura i oprema, tranformatori, telekomunikacije, agregati, brojila',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'boje_lakovi_premazi' => [
            'label' => 'Boje, lakovi, premazi, praškasti materijal, hemijski proizvodi',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'montazne_hale_krovni_sistemi' => [
            'label' => 'Montažne hale, krovni sistemi, pergole, tende',
            'tip_partnera' => 'konstrukcije_i_strukturalni_elementi',
        ],
        'gradjevinski_materijal' => [
            'label' => 'Građevinski materijal, gvožđe, armatura, crepovi, kamen, šljunak i pesak',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'projektovanje_objekata' => [
            'label' => 'Projektovanje objekata, enterijera, mašina, pejzažna arhitektura, BIM modelovanje',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'inzenjerske_delatnosti' => [
            'label' => 'Inženjerske delatnosti i tehničko savetovanje, nadzor, edukacija',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'vodovod_kanalizacija' => [
            'label' => 'Vodovod i kanalizacija, sanitarije, keramika, kupatilski nameštaj',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'autodizalice_kranovi' => [
            'label' => 'Autodizalice, kranovi, radne platforme, skele i oplate',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'proizvodnja_namestaja' => [
            'label' => 'Proizvodnja nameštaja, vrata i prozori, mobilijar, drvna građa, parket, pločasti materijal',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'geodetske_usluge' => [
            'label' => 'Geodetske usluge',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'lajsne_ukrasni_profili' => [
            'label' => 'Lajsne, ukrasni profili, dekorativni elementi',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'sistemi_upravljanje_vodama' => [
            'label' => 'Sistemi za upravljanje vodama, pumpe, kompresori, filteri',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'sigurnosna_oprema' => [
            'label' => 'Sigurnosna oprema i zaštita objekata (kamere, alarmi), tehnička infrastruktura (IT)',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'ventilacija_klimatizacija' => [
            'label' => 'Ventilacija, klimatizacija i grejanje (HVAC)',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'izgradnja_zgrada' => [
            'label' => 'Izgradnja stambenih i nestambenih zgrada, grubi i završni radovi u građevinarstvu',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'pripremna_gradilista' => [
            'label' => 'Pripremna gradilišta, zemljani radovi, postavljanje vodovoda i kanalizacije, odvoz šuta',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'zbrinjavanje_otpada' => [
            'label' => 'Zbrinjavanje otpada i izrada studija, vodoprivreda i komunalne usluge',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'podne_zidne_obloge' => [
            'label' => 'Postavljanje podnih i zidnih obloga',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'elektricne_instalacije' => [
            'label' => 'Postavljanje električnih instalacija',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'investitorske_kompanije' => [
            'label' => 'Investitorske kompanije i upravljanje nekretninama',
            'tip_partnera' => 'investitorska_kompanija',
        ],
        'metalne_konstrukcije' => [
            'label' => 'Metalne konstrukcije i elementi, ograde, šavne cevi i profili, bravarija i varenje',
            'tip_partnera' => 'konstrukcije_i_strukturalni_elementi',
        ],
        'okovi_srafovska_roba' => [
            'label' => 'Okovi, šrafovska roba, sajle, žica, spojni i elementi za fiksaciju',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'fasadne_konstrukcije' => [
            'label' => 'Fasadne konstrukcije i paneli, obloge, profilisani limovi, plastični pločasti elementi',
            'tip_partnera' => 'konstrukcije_i_strukturalni_elementi',
        ],
        'elektro_materijal' => [
            'label' => 'Elektro materijal, oprema i elementi (ormani), rasveta, kablovi',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'ugostiteljska_oprema' => [
            'label' => 'Ugostiteljska oprema i metalni nameštaj',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'laboratorijske_usluge' => [
            'label' => 'Laboratorijske usluge i ispitivanja, sertifikacija',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'protivpozarna_zastita' => [
            'label' => 'Protivpožarna zaštita, projektovanje i oprema',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'prefabrikovane_betonske' => [
            'label' => 'Prefabrikovane betonske konstrukcije, elementi i ploče, svež beton, sečenje betona',
            'tip_partnera' => 'konstrukcije_i_strukturalni_elementi',
        ],
        'usluge_ciscenja' => [
            'label' => 'Usluge čišćenja objekata, površina i okoline, dezinfekcija',
            'tip_partnera' => 'projektovanje_i_usluge',
        ],
        'liftovi' => [
            'label' => 'Liftovi i pokretne stepenice (projektovanje, proizvodnja i servisiranje)',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'rezervoari_tankovi' => [
            'label' => 'Rezervoari, tankovi, separatori, kontejneri',
            'tip_partnera' => 'konstrukcije_i_strukturalni_elementi',
        ],
        'gajenje_biljaka' => [
            'label' => 'Gajenje biljaka i uređenje okoline',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'zanatski_radovi' => [
            'label' => 'Zanatski radovi (molerski, monterski, podovi, gipsarski, parketarski, limarski, stolarski)',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'saobracajnice_putevi' => [
            'label' => 'Izgradnja saobraćajnica i puteva',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
        'proizvodi_od_stakla' => [
            'label' => 'Proizvodi od stakla (fasade, ograde, pregrade, tuš kabine, ogledala)',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'bela_tehnika' => [
            'label' => 'Bela tehnika, uređaji za domaćinstvo, alat, HTZ oprema',
            'tip_partnera' => 'sistemi_oprema_i_uredjaji',
        ],
        'zavese_tepisi' => [
            'label' => 'Zavese i tepisi, galanterija, tekstil, cerade, graverske i štamparske usluge',
            'tip_partnera' => 'gradjevinski_materijal_i_elementi',
        ],
        'hidroizolaterski_radovi' => [
            'label' => 'Hidroizolaterski radovi i oprema (hidranti, ventili)',
            'tip_partnera' => 'gradjevinski_radovi',
        ],
    ],

];
