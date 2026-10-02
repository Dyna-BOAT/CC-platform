<?php

namespace App\Support;

class PredmerPositionKey
{
    public static function normalizeSifra(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/', '', (string) $value));
        if ($s === '' || preg_match('/^\s*[-–—]\s*$/u', $s)) {
            return null;
        }
        if (preg_match('/^\d+,\d+([.,]\d+)?$/u', $s)) {
            $s = str_replace(',', '.', $s);
        }

        return $s;
    }

    /** Celi broj pozicije predmera (R.br.) za uparivanje. */
    public static function pozicijaPredmeraInt(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits !== '' ? (int) $digits : null;
    }

    public static function sifraKey(?string $sifra): ?string
    {
        $n = self::normalizeSifra($sifra);

        return $n !== null ? 'sifra:' . mb_strtolower($n) : null;
    }

    public static function rbKey(?string $rb): ?string
    {
        $int = self::pozicijaPredmeraInt($rb);

        return $int !== null ? 'rb:' . $int : null;
    }

    /**
     * Fallback ključ po opisu (normalizovan) — za PDF/OCR bez šifre.
     */
    public static function opisKey(?string $opis): ?string
    {
        $n = self::normalizeOpis($opis);
        if ($n === null || mb_strlen($n) < 8) {
            return null;
        }

        return 'opis:' . md5($n);
    }

    public static function normalizeOpis(?string $opis): ?string
    {
        if ($opis === null) {
            return null;
        }
        $s = mb_strtolower(trim($opis));
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($s, \Normalizer::FORM_C);
            if (is_string($normalized) && $normalized !== '') {
                $s = $normalized;
            }
        }
        $s = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\u{00AD}"], ' ', $s);
        $s = strtr($s, [
            'š' => 's', 'đ' => 'dj', 'č' => 'c', 'ć' => 'c', 'ž' => 'z',
            'Š' => 's', 'Đ' => 'dj', 'Č' => 'c', 'Ć' => 'c', 'Ž' => 'z',
        ]);
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        $s = trim($s);

        return $s !== '' ? $s : null;
    }

    /**
     * Sličnost dva opisa 0..1 (za fuzzy match).
     */
    public static function opisSimilarity(?string $a, ?string $b): float
    {
        $na = self::normalizeOpis($a);
        $nb = self::normalizeOpis($b);
        if ($na === null || $nb === null) {
            return 0.0;
        }
        if ($na === $nb) {
            return 1.0;
        }
        // containment
        if (str_contains($na, $nb) || str_contains($nb, $na)) {
            $ratio = min(mb_strlen($na), mb_strlen($nb)) / max(mb_strlen($na), mb_strlen($nb));

            return max(0.82, $ratio);
        }
        similar_text($na, $nb, $pct);

        return ((float) $pct) / 100.0;
    }
}
