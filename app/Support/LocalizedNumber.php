<?php

namespace App\Support;

/**
 * Parse numeric strings from Excel / forms into floats for DB storage.
 *
 * Supports:
 * - US: 8,680.00 → 8680.00
 * - EU/SR: 8.680,00 → 8680.00
 * - plain: 8680 / 8680.5
 */
final class LocalizedNumber
{
    public static function parse(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            $n = (float) $value;

            return self::finiteOrNull($n);
        }

        $s = trim((string) $value);
        if (str_starts_with($s, '=')) {
            return null;
        }
        if (PredmerSifra::isSpacedCode($s)) {
            return null;
        }
        $s = str_replace(["\xc2\xa0", "\u{00A0}", ' '], '', $s);
        if ($s === '' || preg_match('/^[-–—]$/u', $s)) {
            return null;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return self::finiteOrNull((float) $s);
        }

        $negative = str_starts_with($s, '-');
        if ($negative) {
            $s = substr($s, 1);
        }

        $hasComma = str_contains($s, ',');
        $hasDot = str_contains($s, '.');

        if ($hasComma && $hasDot) {
            // Last separator is the decimal mark.
            if (strrpos($s, '.') > strrpos($s, ',')) {
                // 8,680.00
                $s = str_replace(',', '', $s);
            } else {
                // 8.680,00
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            }
        } elseif ($hasComma || $hasDot) {
            $sep = $hasComma ? ',' : '.';
            $count = substr_count($s, $sep);

            if ($count > 1) {
                // 1.234.567 or 1,234,567
                $s = str_replace($sep, '', $s);
            } else {
                $lastPos = (int) strrpos($s, $sep);
                $after = substr($s, $lastPos + 1);
                $afterLen = strlen($after);
                $beforeDigits = preg_replace('/\D/', '', substr($s, 0, $lastPos)) ?? '';

                if ($afterLen === 0) {
                    $s = str_replace($sep, '', $s);
                } elseif ($afterLen === 3 && strlen($beforeDigits) > 3) {
                    // 12.345 / 12,345 → thousands
                    $s = str_replace($sep, '', $s);
                } elseif ($afterLen === 3 && $sep === '.' && strlen($beforeDigits) <= 3) {
                    // Ambiguous 8.680 — SR docs usually mean thousands
                    $s = str_replace($sep, '', $s);
                } elseif ($sep === ',') {
                    // 8680,50 or ambiguous 8,680 → decimal comma (SR)
                    $s = str_replace(',', '.', $s);
                }
                // else: 8680.5 — leave as-is
            }
        }

        $s = preg_replace('/[^0-9.]/', '', $s) ?? '';
        if ($s === '' || ! is_numeric($s)) {
            return null;
        }

        $n = (float) $s;
        if ($negative) {
            $n = -$n;
        }

        return self::finiteOrNull($n);
    }

    /**
     * DECIMAL(precision, scale) literal, or null when the value does not fit.
     *
     * PHP's default float cast (precision 14) turns a number just under 1e14
     * into "1.0E+14". MySQL then raises 1264 (out of range) for DECIMAL(18,4).
     * A fixed-point string stays inside the column when the value actually fits.
     */
    public static function toDecimal(mixed $value, int $precision = 18, int $scale = 4): ?string
    {
        if (is_array($value) || is_object($value) || is_bool($value)) {
            return null;
        }

        $n = self::parse($value);
        if ($n === null) {
            return null;
        }

        $scale = max(0, min(8, $scale));
        $formatted = sprintf('%.'.$scale.'F', $n);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $formatted)) {
            return null;
        }

        $negative = str_starts_with($formatted, '-');
        $body = $negative ? substr($formatted, 1) : $formatted;
        $intPart = explode('.', $body, 2)[0];
        $intDigits = strlen(ltrim($intPart, '0'));
        if ($intDigits === 0) {
            $intDigits = 1;
        }
        if ($intDigits > max(1, $precision - $scale)) {
            return null;
        }

        return ($negative ? '-' : '').$body;
    }

    private static function finiteOrNull(float $n): ?float
    {
        return (! is_finite($n) || abs($n) >= 1e14) ? null : $n;
    }
}
