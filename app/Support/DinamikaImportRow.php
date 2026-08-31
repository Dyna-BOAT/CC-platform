<?php

namespace App\Support;

/**
 * Normalizes Excel/CSV heading keys and cell lookup for dinamika import.
 * Maatwebsite slug + BOM/NBSP/zero-width chars often make isset($row['sifra']) fail
 * even when the header looks correct in the flash message.
 */
class DinamikaImportRow
{
    /**
     * @param  array<string|int, mixed>  $row
     * @return array<string, mixed>
     */
    public static function normalize(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $nk = is_string($key) ? self::normalizeKey($key) : (string) $key;
            if ($nk === '') {
                continue;
            }
            if (! array_key_exists($nk, $out) || self::isEmpty($out[$nk])) {
                $out[$nk] = $value;
            }
        }

        return $out;
    }

    public static function normalizeKey(string $key): string
    {
        $key = str_replace("\xEF\xBB\xBF", '', $key);
        $key = str_replace(["\0", "\xc2\xa0"], '', $key);
        if (class_exists(\Normalizer::class)) {
            $key = \Normalizer::normalize($key, \Normalizer::FORM_C) ?: $key;
        }
        $key = preg_replace('/[\x{00A0}\x{200B}\x{200C}\x{200D}\x{FEFF}]/u', '', $key) ?? $key;
        $key = trim($key);
        $key = mb_strtolower($key, 'UTF-8');
        $key = strtr($key, [
            'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
        ]);
        $key = preg_replace('/[\s\-]+/', '_', $key) ?? $key;
        $key = preg_replace('/_+/', '_', $key) ?? $key;

        return trim($key, '_');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    public static function get(array $row, array $keys): mixed
    {
        foreach ($keys as $wanted) {
            $lk = self::normalizeKey($wanted);
            if ($lk === '') {
                continue;
            }
            if (array_key_exists($lk, $row) && ! self::isEmpty($row[$lk])) {
                return $row[$lk];
            }
            foreach ($row as $rk => $rv) {
                if (self::normalizeKey((string) $rk) === $lk && ! self::isEmpty($rv)) {
                    return $rv;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function isBlank(array $row): bool
    {
        foreach ($row as $value) {
            if (! self::isEmpty($value)) {
                return false;
            }
        }

        return true;
    }

    public static function isEmpty(mixed $value): bool
    {
        if ($value === null || $value === false) {
            return true;
        }
        if (is_string($value)) {
            $s = str_replace(["\xc2\xa0", "\0"], ' ', $value);
            $s = trim($s);

            return $s === '';
        }
        if (is_numeric($value)) {
            return false;
        }

        $s = trim((string) $value);

        return $s === '';
    }
}
