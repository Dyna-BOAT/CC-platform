<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Struktura Foldera
    |--------------------------------------------------------------------------
    |
    | Lista svih foldera u sistemu. Struktura je ista za sve projekte.
    | Učitava se iz config/folders/struktrua.csv
    |
    */
    'struktura' => function() {
        $csvFile = config_path('folders/struktrua.csv');
        
        if (!file_exists($csvFile)) {
            return [];
        }

        $folders = [];
        $handle = fopen($csvFile, 'r');
        
        while (($line = fgets($handle)) !== false) {
            $folder = trim($line);
            if (!empty($folder)) {
                $folders[] = $folder;
            }
        }
        
        fclose($handle);
        return $folders;
    },
];
