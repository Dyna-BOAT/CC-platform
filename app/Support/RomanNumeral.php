<?php

namespace App\Support;

class RomanNumeral
{
    private const MAP = [
        1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD',
        100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL',
        10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I',
    ];

    public static function fromInt(int $n): string
    {
        if ($n <= 0) {
            return '';
        }

        $out = '';
        foreach (self::MAP as $value => $symbol) {
            while ($n >= $value) {
                $out .= $symbol;
                $n -= $value;
            }
        }

        return $out;
    }

    /** „po sedmoj privremenoj situaciji“ */
    public static function srZenskiLokativ(int $n): string
    {
        return match ($n) {
            1 => 'PRVOJ',
            2 => 'DRUGOJ',
            3 => 'TREĆOJ',
            4 => 'ČETVRTOJ',
            5 => 'PETOJ',
            6 => 'ŠESTOJ',
            7 => 'SEDMOJ',
            8 => 'OSMOJ',
            9 => 'DEVETOJ',
            10 => 'DESETOJ',
            default => self::fromInt($n),
        };
    }
}
