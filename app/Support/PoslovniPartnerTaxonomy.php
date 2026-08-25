<?php

namespace App\Support;

class PoslovniPartnerTaxonomy
{
    /** @return array<string, string> */
    public static function tipPartneraOptions(): array
    {
        return config('poslovni-partner-taxonomy.tip_partnera', []);
    }

    /** @return array<string> */
    public static function validTipPartneraKeys(): array
    {
        return array_keys(self::tipPartneraOptions());
    }

    public static function tipPartneraLabel(?string $tipPartnera): string
    {
        if ($tipPartnera === null || $tipPartnera === '') {
            return '—';
        }

        return self::tipPartneraOptions()[$tipPartnera] ?? $tipPartnera;
    }

    /**
     * @param  array<int, string>|string|null  $tipPartnera
     */
    public static function tipPartneraLabels(array|string|null $tipPartnera): string
    {
        $values = self::normalizeList($tipPartnera);
        if ($values === []) {
            return '—';
        }

        return implode(', ', array_map(
            static fn (string $key) => self::tipPartneraLabel($key),
            $values
        ));
    }

    /** @return array<string, string> key => label */
    public static function delatnostOptions(): array
    {
        $items = config('poslovni-partner-taxonomy.delatnosti', []);

        return collect($items)
            ->mapWithKeys(fn (array $item, string $key) => [$key => (string) ($item['label'] ?? $key)])
            ->all();
    }

    /** @return array<string> */
    public static function validDelatnostKeys(): array
    {
        return array_keys(config('poslovni-partner-taxonomy.delatnosti', []));
    }

    public static function delatnostLabel(?string $delatnost): string
    {
        if ($delatnost === null || $delatnost === '') {
            return '—';
        }

        return self::delatnostOptions()[$delatnost] ?? $delatnost;
    }

    /**
     * @param  array<int, string>|string|null  $delatnost
     */
    public static function delatnostLabels(array|string|null $delatnost): string
    {
        $values = self::normalizeList($delatnost);
        if ($values === []) {
            return '—';
        }

        return implode(', ', array_map(
            static fn (string $key) => self::delatnostLabel($key),
            $values
        ));
    }

    public static function defaultTipPartneraForDelatnost(?string $delatnost): ?string
    {
        if ($delatnost === null || $delatnost === '') {
            return null;
        }

        $item = config('poslovni-partner-taxonomy.delatnosti.'.$delatnost);

        return is_array($item) ? ($item['tip_partnera'] ?? null) : null;
    }

    /** @return array<string, string> */
    public static function delatnostiForTipPartnera(?string $tipPartnera): array
    {
        if ($tipPartnera === null || $tipPartnera === '') {
            return self::delatnostOptions();
        }

        $items = config('poslovni-partner-taxonomy.delatnosti', []);

        return collect($items)
            ->filter(fn (array $item) => ($item['tip_partnera'] ?? null) === $tipPartnera)
            ->mapWithKeys(fn (array $item, string $key) => [$key => (string) ($item['label'] ?? $key)])
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function delatnostKeysMatchingTerm(string $term): array
    {
        $term = mb_strtolower(trim($term));
        if ($term === '') {
            return [];
        }

        $matches = [];
        foreach (self::delatnostOptions() as $key => $label) {
            if (mb_stripos($label, $term) !== false || mb_stripos($key, $term) !== false) {
                $matches[] = $key;
            }
        }

        return $matches;
    }

    /**
     * Normalize request/DB value to a clean list of taxonomy keys.
     * String may be JSON array, or values separated by | or ;.
     *
     * @param  array<int, mixed>|string|null  $value
     * @return list<string>
     */
    public static function normalizeList(array|string|null $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $value = $decoded;
            } elseif (str_contains($trimmed, '|') || str_contains($trimmed, ';')) {
                $value = preg_split('/[|;]+/', $trimmed) ?: [];
            } else {
                return [$trimmed];
            }
        }

        $out = [];
        foreach ($value as $item) {
            if (! is_string($item) && ! is_numeric($item)) {
                continue;
            }
            $key = trim((string) $item);
            if ($key === '' || in_array($key, $out, true)) {
                continue;
            }
            $out[] = $key;
        }

        return $out;
    }

    /**
     * Resolve tip_partnera keys from Excel (keys or Serbian labels, | / ; separated).
     *
     * @return array{ok: list<string>, invalid: list<string>}
     */
    public static function resolveTipPartneraKeys(array|string|null $raw): array
    {
        return self::resolveAgainstOptions($raw, self::tipPartneraOptions());
    }

    /**
     * Resolve delatnost keys from Excel (keys or Serbian labels, | / ; separated).
     *
     * @return array{ok: list<string>, invalid: list<string>}
     */
    public static function resolveDelatnostKeys(array|string|null $raw): array
    {
        return self::resolveAgainstOptions($raw, self::delatnostOptions());
    }

    /**
     * @param  array<string, string>  $options
     * @return array{ok: list<string>, invalid: list<string>}
     */
    private static function resolveAgainstOptions(array|string|null $raw, array $options): array
    {
        $parts = self::normalizeList($raw);
        $byLabel = [];
        foreach ($options as $key => $label) {
            $byLabel[mb_strtolower(trim($label))] = $key;
        }

        $ok = [];
        $invalid = [];
        foreach ($parts as $part) {
            if (isset($options[$part])) {
                if (! in_array($part, $ok, true)) {
                    $ok[] = $part;
                }
                continue;
            }
            $mapped = $byLabel[mb_strtolower($part)] ?? null;
            if ($mapped !== null) {
                if (! in_array($mapped, $ok, true)) {
                    $ok[] = $mapped;
                }
                continue;
            }
            $invalid[] = $part;
        }

        return ['ok' => $ok, 'invalid' => $invalid];
    }
}
