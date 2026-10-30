<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * PhpSpreadsheet load→save često upiše #REF! / spoljne reference u named range-ove;
 * Excel onda pri otvaranju pokazuje Recovery (Removed Records: Named range).
 */
class SpreadsheetDefinedNameSanitizer
{
    public static function stripBroken(Spreadsheet $spreadsheet): void
    {
        $sheetTitles = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $title = trim((string) $sheet->getTitle());
            if ($title !== '') {
                $sheetTitles[mb_strtolower($title)] = true;
            }
        }

        foreach ($spreadsheet->getDefinedNames() as $defined) {
            $name = (string) $defined->getName();
            if ($name === '') {
                continue;
            }
            $value = trim((string) $defined->getValue());
            if (self::isBrokenValue($value, $sheetTitles)) {
                $spreadsheet->removeDefinedName($name, $defined->getScope());
            }
        }
    }

    /**
     * @param  array<string, true>  $sheetTitles
     */
    private static function isBrokenValue(string $value, array $sheetTitles): bool
    {
        if ($value === '' || $value === '#REF!' || str_contains($value, '#REF!')) {
            return true;
        }
        // Spoljna radna knjiga: [1]Sheet!A1
        if (preg_match('/\[\d+\]/', $value) === 1) {
            return true;
        }
        // Sheet!ref — ako sheet više ne postoji u fajlu
        if (preg_match_all("/(?:'([^']+)'|([A-Za-z0-9_]+))!/u", $value, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $title = trim((string) ($match[1] !== '' ? $match[1] : ($match[2] ?? '')));
                if ($title === '') {
                    continue;
                }
                if (! isset($sheetTitles[mb_strtolower($title)])) {
                    return true;
                }
            }
        }

        return false;
    }
}
