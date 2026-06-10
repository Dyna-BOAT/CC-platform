<?php

namespace App\Support;

final class SrAmountFormat
{
    /** sr-RS: 1.234.567,89 */
    public static function format(float|int|string|null $amount, int $decimals = 2): string
    {
        return number_format((float) ($amount ?? 0), $decimals, ',', '.');
    }
}
