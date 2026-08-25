<?php

/**
 * Poseban pristup tenderskom procesu po e-mailu (bez dodele cele Spatie uloge).
 *
 * Korisnici sa e-mailom iz liste mogu:
 * - upisati / kreirati novi tender
 * - upravljati tenderskim procesom (tim, izmena, dokumentacija, izlazne ponude, upiti)
 *
 * Ne dobijaju admin, TEP 0 izmene, ni druge uloge.
 *
 * Dodavanje korisnika: upišite e-mail (malo/veliko slovo nije bitno) u niz ispod,
 * zatim na serveru: php artisan config:clear
 */
return [
    'process_manager_emails' => [
        'gnjidic@structuraconcept.com',
    ],
];
