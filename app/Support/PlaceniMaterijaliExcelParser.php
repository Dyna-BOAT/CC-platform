<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PlaceniMaterijaliExcelParser
{
    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{
     *     header_index: int,
     *     columns: array<string, int>,
     *     data_rows: array<int, array<int, mixed>>
     * }
     */
    public static function detectLayout(array $rows): array
    {
        $headerIndex = null;
        $columns = [];

        foreach (array_slice($rows, 0, 15, true) as $idx => $row) {
            $map = self::mapHeaderRow($row);
            if ($map !== []) {
                $headerIndex = (int) $idx;
                $columns = $map;
                break;
            }
        }

        if ($headerIndex === null) {
            return ['header_index' => 0, 'columns' => [], 'data_rows' => []];
        }

        $dataRows = [];
        foreach ($rows as $idx => $row) {
            if ($idx <= $headerIndex) {
                continue;
            }
            if (self::isEmptyRow($row)) {
                continue;
            }
            $dataRows[] = $row;
        }

        return [
            'header_index' => $headerIndex,
            'columns' => $columns,
            'data_rows' => $dataRows,
        ];
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<string, mixed>|null
     */
    public static function rowToPayload(array $row, array $columns): ?array
    {
        $get = fn (string $key) => self::cell($row, $columns[$key] ?? null);

        $sifra = self::stringVal($get('sifra_artikla'));
        $naziv = self::stringVal($get('naziv_artikla'));
        $partnerSifra = self::stringVal($get('sifra_partnera'));
        $partnerNaziv = self::stringVal($get('naziv_partnera'));
        $brojDok = self::stringVal($get('broj_dokumenta'));

        if ($sifra === '' && $naziv === '' && $partnerSifra === '' && $brojDok === '') {
            return null;
        }

        if ($sifra === '' && $naziv === '' && ($partnerSifra !== '' || $brojDok !== '')) {
            return null;
        }

        return [
            'sifra_artikla' => $sifra ?: null,
            'naziv_artikla' => $naziv ?: null,
            'kolicina' => self::decimalVal($get('kolicina')),
            'jedinica_mere' => self::stringVal($get('jedinica_mere')) ?: null,
            'sifra_partnera' => $partnerSifra ?: null,
            'naziv_partnera' => $partnerNaziv ?: null,
            'broj_dokumenta' => $brojDok ?: null,
            'rok_placanja' => self::dateVal($get('rok_placanja')),
            'datum_izdavanja' => self::dateVal($get('datum_izdavanja')),
            'datum_prometa' => self::dateVal($get('datum_prometa')),
            'iznos_bez_pdv' => self::decimalVal($get('iznos_bez_pdv')),
            'iznos_sa_pdv' => self::decimalVal($get('iznos_sa_pdv')),
        ];
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<string, int>
     */
    private static function mapHeaderRow(array $row): array
    {
        $aliases = [
            'sifra_artikla' => ['sifra artikla', 'šifra artikla'],
            'naziv_artikla' => ['naziv artikla'],
            'kolicina' => ['suma(kolicina)', 'suma(količina)', 'kolicina', 'količina'],
            'jedinica_mere' => ['jed. mere', 'jed mere', 'jedinica mere', 'jm'],
            'sifra_partnera' => ['sifra poslovnog partnera', 'šifra poslovnog partnera', 'sifra partnera'],
            'naziv_partnera' => ['naziv poslovnog partnera', 'naziv partnera'],
            'broj_dokumenta' => ['broj dokumenta'],
            'rok_placanja' => ['rok placanja', 'rok plaćanja'],
            'datum_izdavanja' => ['datum izdavanja'],
            'datum_prometa' => ['datum prometa'],
            'iznos_bez_pdv' => [
                'suma(faktrisano bez pdv)',
                'suma(fakturisano bez pdv)',
                'fakturisano bez pdv',
            ],
            'iznos_sa_pdv' => [
                'suma(faktrisano sa pdv)',
                'suma(fakturisano sa pdv)',
                'fakturisano sa pdv',
            ],
        ];

        $normalized = [];
        foreach ($row as $colIdx => $cell) {
            $norm = self::normHeader((string) $cell);
            if ($norm !== '') {
                $normalized[$colIdx] = $norm;
            }
        }

        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ($normalized as $colIdx => $norm) {
                foreach ($names as $name) {
                    if ($norm === self::normHeader($name) || str_contains($norm, self::normHeader($name))) {
                        $map[$field] = (int) $colIdx;
                        break 2;
                    }
                }
            }
        }

        $required = ['sifra_artikla', 'naziv_artikla', 'broj_dokumenta'];
        foreach ($required as $req) {
            if (! isset($map[$req])) {
                return [];
            }
        }

        return $map;
    }

    private static function normHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['š', 'č', 'ć', 'ž', 'đ'], ['s', 'c', 'c', 'z', 'd'], $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value, " \t\n\r\0\x0B.");
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private static function isEmptyRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private static function cell(array $row, ?int $index): mixed
    {
        if ($index === null) {
            return null;
        }

        return $row[$index] ?? null;
    }

    private static function stringVal(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return trim((string) $value);
    }

    public static function decimalVal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return round((float) $value, 4);
        }

        $s = trim((string) $value);
        $s = str_replace([' ', "\xc2\xa0"], '', $s);
        $s = rtrim($s, '.');

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+\.\d+$/', $s)) {
            $s = str_replace(',', '', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }

        if (! is_numeric($s)) {
            return null;
        }

        return round((float) $s, 4);
    }

    public static function dateVal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        $s = trim((string) $value);
        $s = rtrim($s, '.');

        foreach (['d.m.Y', 'j.n.Y', 'd.m.y', 'Y-m-d'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $s)->toDateString();
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
