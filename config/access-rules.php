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
 * Primjeri:
 * - 'Rukovodilac*' → sve uloge koje počinju sa 'Rukovodilac'
 * - 'Koordinator projekta' → egzaktno poklapanje
 */

return [
    'access_rules' => [
        'Rukovodioci' => [
            'roles' => ['Rukovodilac*'], // * znači prefix match
            'folders' => [
                '000 Administracija',
                '300 Izvođenje',
                '600 BZnR',
                '400 Izmene',
            ]
        ],
        'Koordinatori' => [
            'roles' => ['Koordinator projekta'],
            'folders' => [
                '500 Planiranje',
                '700 Izveštavanje',
            ]
        ],
        // Dodajte nova pravila ovdje:
        // 'NovoNazivPravila' => [
        //     'roles' => ['Uloga1*', 'Uloga2'],
        //     'folders' => ['Folder1', 'Folder2']
        // ]
    ]
];
