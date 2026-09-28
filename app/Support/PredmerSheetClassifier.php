<?php

namespace App\Support;

/**
 * Detekcija sheetova koji nisu detaljne pozicije (rekapitulacija, naslovna, sadržaj…).
 */
class PredmerSheetClassifier
{
    /** @var list<string> */
    private const SKIP_NAME_PARTS = [
        'rekapitulacija',
        'рекапитулација',
        'rekap',
        'pregled',
        'преглед',
        'naslovna',
        'насловна',
        'sadržaj',
        'sadrzaj',
        'садржај',
        'cover',
        'index',
        'spisak',
        'списак',
    ];

    /**
     * Sheet namenjen sažetku / naslovu — ne treba ulaziti u match pozicija (osim ako korisnik eksplicitno uključi).
     */
    public static function isRecapOrNonPositionSheet(string $sheetName): bool
    {
        $n = self::normalizeName($sheetName);
        if ($n === '') {
            return false;
        }

        foreach (self::SKIP_NAME_PARTS as $skip) {
            if (str_contains($n, $skip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sheet verovatno nosi pozicije (grupa radova) — za default selekciju u Pripremi predmera.
     */
    public static function isLikelyPositionSheet(string $sheetName): bool
    {
        $n = self::normalizeName($sheetName);
        if ($n === '' || preg_match('/^sheet\d+$/', $n)) {
            return false;
        }

        return ! self::isRecapOrNonPositionSheet($sheetName);
    }

    /**
     * @param  list<string>  $available
     * @return list<string>
     */
    public static function defaultSheetsForParse(array $available): array
    {
        return array_values(array_filter(
            $available,
            static fn ($s) => is_string($s) && $s !== '' && ! self::isRecapOrNonPositionSheet($s)
        ));
    }

    /**
     * @param  list<string>  $available
     * @param  list<string>|null  $userSelection  null = nije eksplicitno; [] = eksplicitno nijedan
     * @return list<string>|null  null = svi sheetovi u fajlu (reader); inače filter lista
     */
    public static function resolveSheetsToParse(array $available, ?array $userSelection, bool $explicit): ?array
    {
        if ($explicit) {
            $selected = is_array($userSelection)
                ? array_values(array_filter(array_map('strval', $userSelection), static fn ($s) => $s !== ''))
                : [];

            return $selected;
        }

        if (is_array($userSelection) && $userSelection !== []) {
            return array_values(array_filter(array_map('strval', $userSelection), static fn ($s) => $s !== ''));
        }

        $defaults = self::defaultSheetsForParse($available);

        // Ako su svi sheetovi „rekap” tipa — ne blokiraj potpuno (bolje pokušati parsirati)
        if ($defaults === [] && $available !== []) {
            return null;
        }

        return $defaults;
    }

    private static function normalizeName(string $sheetName): string
    {
        $n = mb_strtolower(trim($sheetName));
        // Multi-upload label u UI: "F2: Rekapitulacija"
        if (preg_match('/^f\d+:\s*(.+)$/u', $n, $m)) {
            $n = trim($m[1]);
        }

        return $n;
    }
}
