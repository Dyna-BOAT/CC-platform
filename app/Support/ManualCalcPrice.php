<?php

namespace App\Support;

/**
 * Jedinična cena ručne kalkulacije: broj posle poslednjeg =, ili ceo tekst ako je broj.
 * Leva strana jednakosti se ne računa.
 */
final class ManualCalcPrice
{
    public static function fromText(?string $text): ?float
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        $eq = mb_strrpos($text, '=');
        if ($eq !== false) {
            return self::numberOnly(trim(mb_substr($text, $eq + 1)));
        }

        return self::numberOnly($text);
    }

    private static function numberOnly(string $token): ?float
    {
        $token = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', trim($token));
        if ($token === '' || ! preg_match('/^-?[\d.,]+$/', $token)) {
            return null;
        }

        return LocalizedNumber::parse($token);
    }
}
