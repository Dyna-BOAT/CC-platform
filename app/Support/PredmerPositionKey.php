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
}
