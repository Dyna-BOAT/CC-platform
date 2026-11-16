<?php

/**
 * Uloge koje vide osetljive finansijske podatke (Gantt iznosi, ugovori kooperanta na kartici partnera, itd.).
 * Dodajte tačan naziv uloge kako stoji u Spatie (roles.name).
 *
 * Finansije vide direktori, posebna uloga Finansije i administratori.
 * Koordinator projekta i samostalna uloga Istraživanje i razvoj nemaju pristup.
 */
return [
    'roles' => array_values(array_unique(array_merge(
        ['admin', 'superadmin', 'Finansije'],
        \App\Support\UserRoleAccess::DIRECTOR_ROLES,
    ))),
];
