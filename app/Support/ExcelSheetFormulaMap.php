<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\ReferenceHelper;
use ZipArchive;

/**
 * Formule iz xlsx XML-a, uključujući deljene (shared) formule koje PhpSpreadsheet
 * ponekad ostavi kao izračunatu nulu.
 *
 * @return array<string, array<string, string>> sheet title => coordinate => =formula
 */
class ExcelSheetFormulaMap
{
    /**
     * @return array<string, array<string, string>>
     */
    public static function fromFile(string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (! in_array($ext, ['xlsx', 'xlsm'], true) || ! is_file($path)) {
            return [];
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }
        $sheets = self::sheetPaths($zip);
        $out = [];
        foreach ($sheets as $title => $sheetPath) {
            $xml = $zip->getFromName($sheetPath);
            if (! is_string($xml) || $xml === '') {
                continue;
            }
            $parsed = self::parseSheet($xml);
            if ($parsed !== []) {
                $out[$title] = $parsed;
            }
        }
        $zip->close();

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private static function sheetPaths(ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbook) || ! is_string($rels)) {
            return [];
        }
        $workbookXml = simplexml_load_string($workbook);
        $relsXml = simplexml_load_string($rels);
        if ($workbookXml === false || $relsXml === false) {
            return [];
        }
        $targets = [];
        foreach ($relsXml->Relationship as $rel) {
            $id = (string) $rel['Id'];
            $target = (string) $rel['Target'];
            if ($id === '' || $target === '') {
                continue;
            }
            $target = ltrim(str_replace('\\', '/', $target), '/');
            if (! str_starts_with($target, 'xl/')) {
                $target = 'xl/'.preg_replace('#^\./#', '', $target);
            }
            $targets[$id] = $target;
        }
        $out = [];
        $workbookXml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbookXml->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $nodes = $workbookXml->xpath('//m:sheet') ?: [];
        foreach ($nodes as $sheet) {
            $name = (string) $sheet['name'];
            $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if ($name === '' || $rid === '' || ! isset($targets[$rid])) {
                continue;
            }
            $out[trim($name)] = $targets[$rid];
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private static function parseSheet(string $xml): array
    {
        $sheet = simplexml_load_string($xml);
        if ($sheet === false) {
            return [];
        }
        $sheet->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $cells = $sheet->xpath('//m:c[m:f]') ?: [];
        $shared = [];
        $pending = [];
        $out = [];
        foreach ($cells as $cell) {
            $coord = strtoupper((string) $cell['r']);
            if ($coord === '') {
                continue;
            }
            $formulaNode = $cell->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main')->f;
            if ($formulaNode === null || (string) $formulaNode === '' && $formulaNode->attributes() === null) {
                $formulaNode = $cell->f ?? null;
            }
            if ($formulaNode === null) {
                continue;
            }
            $kind = strtolower((string) $formulaNode['t']);
            $text = trim((string) $formulaNode);
            if ($kind === 'shared') {
                $si = (string) $formulaNode['si'];
                if ($text !== '') {
                    $shared[$si] = ['coord' => $coord, 'formula' => self::normalize($text)];
                    $out[$coord] = $shared[$si]['formula'];
                } else {
                    $pending[] = [$coord, $si];
                }
                continue;
            }
            if ($text === '') {
                continue;
            }
            $out[$coord] = self::normalize($text);
        }
        foreach ($pending as [$coord, $si]) {
            if (! isset($shared[$si])) {
                continue;
            }
            $out[$coord] = self::shift($shared[$si]['formula'], $shared[$si]['coord'], $coord);
        }

        return $out;
    }

    private static function normalize(string $formula): string
    {
        $formula = ltrim($formula);
        if (! str_starts_with($formula, '=')) {
            $formula = '='.$formula;
        }

        return $formula;
    }

    private static function shift(string $formula, string $from, string $to): string
    {
        try {
            $origin = Coordinate::indexesFromString($from);
            $target = Coordinate::indexesFromString($to);
        } catch (\Throwable) {
            return $formula;
        }
        $colDelta = (int) $target[0] - (int) $origin[0];
        $rowDelta = (int) $target[1] - (int) $origin[1];
        if ($colDelta === 0 && $rowDelta === 0) {
            return $formula;
        }

        return ReferenceHelper::getInstance()->updateFormulaReferencesAnyWorksheet($formula, $colDelta, $rowDelta);
    }
}
