<?php

return [
    'default_kurs_eur_rsd' => (float) env('SITUACIJA_DEFAULT_KURS_EUR_RSD', 117.0),

    // Putanja na Google Drive-u (relativno na folder projekta), npr. "4.0 Finansije/Obračun situacija.xlsx"
    'drive_path_template' => env('SITUACIJA_OBRACUN_DRIVE_PATH', '4.0 Finansije/Obračun situacija.xlsx'),

    // Po situaciji: {situacija_slug} = naziv situacije (skraćeno)
    'situacija_drive_path_template' => env(
        'SITUACIJA_OBRACUN_SITUACIJA_DRIVE_PATH',
        '4.0 Finansije/Obračun situacija/{situacija_slug}.xlsx'
    ),
];
