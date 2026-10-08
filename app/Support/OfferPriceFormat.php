<?php

namespace App\Support;

/**
 * Ispis cena posle obračuna marže.
 * Podrazumevani oblik je isti kao vrednost ponude: 1.500.000,00
 */
class OfferPriceFormat
{
    public const DEFAULT = 'sr_2';

    /**
     * @return array<string, array{label: string, decimals: int, decimal: string, thousands: string, excel: string}>
     */
    public static function options(): array
    {
        return [
            'sr_2' => [
                'label' => '1.500.000,00 — kao vrednost ponude',
                'decimals' => 2,
                'decimal' => ',',
                'thousands' => '.',
                'excel' => '#,##0.00',
            ],
            'dot_2' => [
                'label' => '1500000.00 — tačka je ostatak',
                'decimals' => 2,
                'decimal' => '.',
                'thousands' => '',
                'excel' => '0.00',
            ],
            'sr_0' => [
                'label' => '1.500.000 — bez decimala',
                'decimals' => 0,
                'decimal' => ',',
                'thousands' => '.',
                'excel' => '#,##0',
            ],
            'sr_4' => [
                'label' => '1.500.000,0000 — četiri decimale',
                'decimals' => 4,
                'decimal' => ',',
                'thousands' => '.',
                'excel' => '#,##0.0000',
            ],
            'sr_plain' => [
                'label' => '1500000,00 — bez razdvajača hiljada',
                'decimals' => 2,
                'decimal' => ',',
                'thousands' => '',
                'excel' => '0.00',
            ],
            'en_2' => [
                'label' => '1,500,000.00 — tačka kao decimala',
                'decimals' => 2,
                'decimal' => '.',
                'thousands' => ',',
                'excel' => '#,##0.00',
            ],
        ];
    }

    public static function normalize(?string $key): string
    {
        $key = trim((string) $key);

        return isset(self::options()[$key]) ? $key : self::DEFAULT;
    }

    /**
     * @return array{label: string, decimals: int, decimal: string, thousands: string, excel: string}
     */
    public static function option(?string $key): array
    {
        return self::options()[self::normalize($key)];
    }

    public static function decimals(?string $key): int
    {
        return self::option($key)['decimals'];
    }

    public static function excelCode(?string $key): string
    {
        return self::option($key)['excel'];
    }

    public static function format(mixed $value, ?string $key): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $opt = self::option($key);

        return number_format((float) $value, $opt['decimals'], $opt['decimal'], $opt['thousands']);
    }

    public static function round(mixed $value, ?string $key): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, self::decimals($key));
    }

    /**
     * @return array<string, array{decimals: int, decimal: string, thousands: string}>
     */
    public static function forJs(): array
    {
        $out = [];
        foreach (self::options() as $key => $opt) {
            $out[$key] = [
                'decimals' => $opt['decimals'],
                'decimal' => $opt['decimal'],
                'thousands' => $opt['thousands'],
            ];
        }

        return $out;
    }
}
