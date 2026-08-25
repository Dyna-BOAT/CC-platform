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
}
