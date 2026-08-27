<?php

namespace App\Services\Dinamika;

class DinamikaDependencyParser
{
    public const TYPES = ['FS', 'SS', 'FF', 'SF'];

    /**
     * Parse MS Project predecessor/successor text into tokens.
     *
     * Examples: "2", "2SS+10 days", "24,30SS+10 days", "6SS+72 days,5SS+10 days,8SS"
     *
     * @return list<array{msp_id: int, type: string, lag_days: int}>
     */
    public static function parse(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[,;]+/', $raw) ?: [];
        $out = [];
        $seen = [];

        foreach ($parts as $part) {
            $token = self::parseToken(trim($part));
            if ($token === null) {
                continue;
            }
            $key = $token['msp_id'].'|'.$token['type'].'|'.$token['lag_days'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $token;
        }

        return $out;
    }

    /**
     * @return array{msp_id: int, type: string, lag_days: int}|null
     */
    public static function parseToken(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (! preg_match(
            '/^(\d+)\s*(FS|SS|FF|SF)?\s*(?:([+-])\s*(\d+(?:[.,]\d+)?)\s*(days?|d|dana?|edn|wks?|weeks?|w)?)?\s*$/iu',
            $raw,
            $m
        )) {
            return null;
        }

        $mspId = (int) $m[1];
        if ($mspId <= 0) {
            return null;
        }

        $type = strtoupper(trim((string) ($m[2] ?? '')));
        if ($type === '' || ! in_array($type, self::TYPES, true)) {
            $type = 'FS';
        }

        $lagDays = 0;
        if (isset($m[3], $m[4]) && $m[4] !== '') {
            $amount = (float) str_replace(',', '.', $m[4]);
            $unit = strtolower(trim((string) ($m[5] ?? 'd')));
            if (in_array($unit, ['wk', 'wks', 'week', 'weeks', 'w'], true)) {
                $amount *= 7;
            }
            $lagDays = (int) round($amount);
            if ($m[3] === '-') {
                $lagDays *= -1;
            }
        }

        return [
            'msp_id' => $mspId,
            'type' => $type,
            'lag_days' => $lagDays,
        ];
    }

    public static function format(int $mspId, string $type = 'FS', int $lagDays = 0): string
    {
        $type = strtoupper($type);
        if (! in_array($type, self::TYPES, true)) {
            $type = 'FS';
        }

        if ($lagDays === 0 && $type === 'FS') {
            return (string) $mspId;
        }

        $out = (string) $mspId.$type;
        if ($lagDays !== 0) {
            $out .= ($lagDays > 0 ? '+' : '').$lagDays.' days';
        }

        return $out;
    }

    /**
     * @param list<array{msp_id: int, type?: string, lag_days?: int}> $tokens
     */
    public static function formatList(array $tokens): string
    {
        $parts = [];
        $seen = [];
        foreach ($tokens as $token) {
            $mspId = (int) ($token['msp_id'] ?? 0);
            if ($mspId <= 0) {
                continue;
            }
            $type = (string) ($token['type'] ?? 'FS');
            $lag = (int) ($token['lag_days'] ?? 0);
            $formatted = self::format($mspId, $type, $lag);
            if (isset($seen[$formatted])) {
                continue;
            }
            $seen[$formatted] = true;
            $parts[] = $formatted;
        }

        return implode(',', $parts);
    }

    public static function displayLabel(int $mspId, string $type, int $lagDays, string $name): string
    {
        $core = self::format($mspId, $type, $lagDays);
        $name = trim($name);

        return $name === '' ? $core : $core.' — '.$name;
    }
}
