<?php

/**
 * Uloge koje vide osetljive finansijske podatke (Gantt iznosi, ugovori kooperanta na kartici partnera, itd.).
 * Dodajte tačan naziv uloge kako stoji u Spatie (roles.name).
 *
 * Gantt / finansije: admin, Direktor, Izvršni direktor, Istraživanje i razvoj, Koordinator projekta.
 * Direktor istraživanja i razvoja (Direktor razvoja) namerno nije na listi.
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
        'Istraživanje i razvoj',
        'Istrazivanje i razvoj',
        'Koordinator projekta',
    ],
];
