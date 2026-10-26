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
        return self::read($path)['formulas'];
    }

    /**
     * Formule i Excelov keš `<v>` pored formule. Deljeni opseg `ref` dobija formulu na svakoj ćeliji.
     *
     * @return array{formulas: array<string, array<string, string>>, cached: array<string, array<string, float>>}
     */
    public static function read(string $path): array
    {
        $empty = ['formulas' => [], 'cached' => []];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
        if (! in_array($ext, ['xlsx', 'xlsm'], true) || ! is_file($path)) {
            return $empty;
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return $empty;
        }
        $sheets = self::sheetPaths($zip);
        $formulas = [];
        $cached = [];
        foreach ($sheets as $title => $sheetPath) {
            $xml = $zip->getFromName($sheetPath);
            if (! is_string($xml) || $xml === '') {
                continue;
            }
            $parsed = self::parseSheet($xml);
            if ($parsed['formulas'] !== []) {
                $formulas[$title] = $parsed['formulas'];
            }
            if ($parsed['cached'] !== []) {
                $cached[$title] = $parsed['cached'];
            }
        }
        $zip->close();

        return ['formulas' => $formulas, 'cached' => $cached];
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
     * @return array{formulas: array<string, string>, cached: array<string, float>}
     */
    private static function parseSheet(string $xml): array
    {
        $empty = ['formulas' => [], 'cached' => []];
        $sheet = simplexml_load_string($xml);
        if ($sheet === false) {
            return $empty;
        }
        $sheet->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $cells = $sheet->xpath('//m:c') ?: [];
        $shared = [];
        $pending = [];
        $out = [];
        $cached = [];
        foreach ($cells as $cell) {
            $coord = strtoupper((string) $cell['r']);
            if ($coord === '') {
                continue;
            }
            $cachedNumber = self::cachedNumber($cell, $ns);
            if ($cachedNumber !== null) {
                $cached[$coord] = $cachedNumber;
            }
            $formulaNode = null;
            foreach ($cell->children($ns)->f as $candidate) {
                $formulaNode = $candidate;
                break;
            }
            if ($formulaNode === null) {
                continue;
            }
            $attrs = $formulaNode->attributes();
            $kind = strtolower(trim((string) ($attrs['t'] ?? '')));
            $text = trim((string) $formulaNode);
            if ($kind === 'shared') {
                $si = (string) ($attrs['si'] ?? '');
                if ($text !== '') {
                    $shared[$si] = [
                        'coord' => $coord,
                        'formula' => self::normalize($text),
                        'ref' => trim((string) ($attrs['ref'] ?? '')),
                    ];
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
            if (! isset($shared[$si]) || isset($out[$coord])) {
                continue;
            }
            $out[$coord] = self::shift($shared[$si]['formula'], $shared[$si]['coord'], $coord);
        }
        foreach ($shared as $master) {
            foreach (self::cellsInRef($master['ref']) as $coord) {
                if (isset($out[$coord])) {
                    continue;
                }
                $out[$coord] = self::shift($master['formula'], $master['coord'], $coord);
            }
        }

        return ['formulas' => $out, 'cached' => $cached];
    }

    private static function cachedNumber(\SimpleXMLElement $cell, string $ns): ?float
    {
        $type = strtolower(trim((string) $cell['t']));
        if ($type !== '' && $type !== 'n') {
            return null;
        }
        $valueNode = $cell->children($ns)->v;
        if ($valueNode === null) {
            $valueNode = $cell->v ?? null;
        }
        if ($valueNode === null) {
            return null;
        }
        $text = trim((string) $valueNode);
        if ($text === '' || ! is_numeric($text)) {
            return null;
        }

        return (float) $text;
    }

    /**
     * @return list<string>
     */
    private static function cellsInRef(string $ref): array
    {
        $ref = str_replace('$', '', trim($ref));
        if ($ref === '' || ! str_contains($ref, ':')) {
            return [];
        }
        try {
            [$start, $end] = Coordinate::rangeBoundaries($ref);
        } catch (\Throwable) {
            return [];
        }
        $c1 = (int) $start[0];
        $r1 = (int) $start[1];
        $c2 = (int) $end[0];
        $r2 = (int) $end[1];
        if ($c2 < $c1 || $r2 < $r1) {
            return [];
        }
        if (($r2 - $r1 + 1) * ($c2 - $c1 + 1) > 20000) {
            $r2 = min($r2, $r1 + 4999);
            $c2 = min($c2, $c1 + 40);
        }
        $out = [];
        for ($row = $r1; $row <= $r2; $row++) {
            for ($col = $c1; $col <= $c2; $col++) {
                $out[] = Coordinate::stringFromColumnIndex($col).$row;
            }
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
