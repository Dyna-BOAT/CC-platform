<?php

namespace App\Support;

final class PredmerSifra
{
    public static function normalize(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        $c = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', (string) $code);
        $c = trim(preg_replace('/\s+/', ' ', $c));
        $c = rtrim($c, ". \t\n\r");
        if ($c !== '' && preg_match('/^\d+,\d+([.,]\d+)?$/u', $c)) {
            $c = str_replace(',', '.', $c);
        }

        return $c === '' ? null : $c;
    }

    /** Tekst šifre iz ćelije, npr. 30.301 ili 30.301,00. Ne pretvara se u broj. */
    public static function isCellCode(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }

        return (bool) preg_match('/^\d{1,4}(?:\.\d{1,4}){2,}(?:,\d{2})?$/u', $value)
            || (bool) preg_match('/^\d{1,4}\.\d{3}(?:,\d{2})?$/u', $value)
            || self::isSpacedCode($value);
    }

    /** Šifra sa razmacima, npr. 2 1 2. Nije hiljadarka 1 250. */
    public static function isSpacedCode(string $value): bool
    {
        $value = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', trim($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        if (! preg_match('/^\d{1,4}(?: \d{1,4})+$/u', $value)) {
            return false;
        }
        $parts = explode(' ', $value);
        $thousands = strlen($parts[0]) <= 3;
        for ($i = 1, $n = count($parts); $i < $n; $i++) {
            if (strlen($parts[$i]) !== 3) {
                $thousands = false;
                break;
            }
        }

        return ! $thousands;
    }

    /** @return int[] */
    /** Hijerarhijska šifra predmera, npr. 7.1 ili 7.1.2 — nije običan RB. */
    public static function isHierarchical(?string $code): bool
    {
        $c = self::normalize($code);
        if ($c === null) {
            return false;
        }

        return (bool) preg_match('/^\d+\.\d+(\.\d+){0,4}$/u', $c);
    }

    public static function parts(?string $code): array
    {
        $c = self::normalize($code);
        if ($c === null) {
            return [];
        }
        if (!str_contains($c, '.')) {
            return ctype_digit($c) ? [(int) $c] : [];
        }
        $out = [];
        foreach (array_filter(explode('.', $c), fn ($p) => trim($p) !== '') as $p) {
            $p = trim($p);
            $out[] = ctype_digit($p) ? (int) $p : (int) preg_replace('/\D+/', '', $p);
        }
        return $out;
    }

    public static function compare(?string $a, ?string $b): int
    {
        $pa = self::parts($a);
        $pb = self::parts($b);
        $len = max(count($pa), count($pb));
        for ($i = 0; $i < $len; $i++) {
            $va = $pa[$i] ?? -1;
            $vb = $pb[$i] ?? -1;
            if ($va !== $vb) {
                return $va <=> $vb;
            }
        }
        return strcmp(self::normalize($a) ?? '', self::normalize($b) ?? '');
    }
}
