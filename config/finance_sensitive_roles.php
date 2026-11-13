<?php

/**
 * Uloge koje vide osetljive finansijske podatke (Gantt iznosi, ugovori kooperanta na kartici partnera, itd.).
 * Dodajte tačan naziv uloge kako stoji u Spatie (roles.name).
 *
 * Gantt / finansije: admin, Direktor, Izvršni direktor, Direktor razvoja, Istraživanje i razvoj, Koordinator projekta.
 * Pretragu po kontu vidi samo admin i uloga Direktor, ne Direktor razvoja.
 */
return [
    'roles' => [
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Izvršni direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'Direktor razvoja',
        'Direktor istraživanje i razvoj',
        'Direktor istrazivanje i razvoj',
        'Istraživanje i razvoj',
        'Istrazivanje i razvoj',
        'Koordinator projekta',
    ],
];
